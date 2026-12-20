<?php
declare(strict_types=1);

/** Core queue logic: check-in, calling next, position and wait estimate. */
class QueueService
{
    public function __construct(private PDO $db, private ?SmsService $sms = null, private string $publicUrl = '') {}

    // ---------- Pure functions (unit-testable without a database) ----------

    /** Estimated wait in minutes = people ahead x average minutes per patient. */
    public static function estimateWait(int $ahead, int $avgMinutes): int
    {
        return max(0, $ahead) * max(0, $avgMinutes);
    }

    /** Emergencies first, then lowest queue number. */
    public static function sortQueue(array $entries): array
    {
        usort($entries, function (array $a, array $b): int {
            return [(int)$b['is_emergency'], (int)$a['queue_number']]
               <=> [(int)$a['is_emergency'], (int)$b['queue_number']];
        });
        return $entries;
    }

    // ---------- Database operations ----------

    /** Patient arrives: create a queue entry with today's next number. */
    public function checkIn(int $appointmentId, int $patientId): int
    {
        $today = date('Y-m-d');
        $lockName = 'clinic_queue_' . md5((string)$this->db->query('SELECT DATABASE()')->fetchColumn()) . '_' . $today;
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Check-in is busy. Please try again.');

        try {
            for ($attempt = 0; ; $attempt++) {
                $this->db->beginTransaction();
                try {
                    $st = $this->db->prepare(
                        "SELECT * FROM appointments WHERE appointment_id=? AND patient_id=? FOR UPDATE"
                    );
                    $st->execute([$appointmentId, $patientId]);
                    $appt = $st->fetch();

                    if (!$appt)                          throw new RuntimeException('Appointment not found.');
                    if ($appt['status'] !== 'booked')    throw new RuntimeException('This appointment cannot be checked in.');
                    if ($appt['appointment_date'] !== $today)
                        throw new RuntimeException('You can only check in on the day of your appointment.');

                    $n = $this->db->prepare(
                        "SELECT COALESCE(MAX(queue_number),0)+1 FROM queue_entries WHERE queue_date=? FOR UPDATE"
                    );
                    $n->execute([$today]);
                    $number = (int)$n->fetchColumn();

                    $ins = $this->db->prepare(
                        "INSERT INTO queue_entries (appointment_id, queue_date, queue_number) VALUES (?,?,?)"
                    );
                    $ins->execute([$appointmentId, $today, $number]);
                    $queueId = (int)$this->db->lastInsertId();

                    $this->db->prepare("UPDATE appointments SET status='checked_in' WHERE appointment_id=?")
                             ->execute([$appointmentId]);
                    $this->db->commit();
                    break;
                } catch (Throwable $e) {
                    if ($this->db->inTransaction()) $this->db->rollBack();
                    if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1062, 1205, 1213], true) && $attempt < 4) {
                        continue;
                    }
                    throw $e;
                }
            }
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }

        [$ahead, $wait] = $this->positionOf($queueId);
        $this->notify($queueId, 'queue_update',
            "Clinic: you are checked in. Queue no. $number, $ahead ahead of you, about $wait min wait.");
        return $queueId;
    }

    /** @return array [peopleAhead, estimatedWaitMinutes] */
    public function positionOf(int $queueId): array
    {
        $st = $this->db->prepare(
            "SELECT q.queue_date, q.queue_number, q.is_emergency, s.avg_minutes
               FROM queue_entries q
               JOIN appointments a ON a.appointment_id = q.appointment_id
               JOIN services s     ON s.service_id = a.service_id
              WHERE q.queue_id=?"
        );
        $st->execute([$queueId]);
        $me = $st->fetch();
        if (!$me) return [0, 0];

        $c = $this->db->prepare(
            "SELECT COUNT(*) FROM queue_entries
              WHERE queue_date=? AND status='waiting' AND queue_id<>?
                AND (is_emergency > ? OR (is_emergency = ? AND queue_number < ?))"
        );
        $c->execute([$me['queue_date'], $queueId, $me['is_emergency'], $me['is_emergency'], $me['queue_number']]);
        $ahead = (int)$c->fetchColumn();
        return [$ahead, self::estimateWait($ahead, (int)$me['avg_minutes'])];
    }

    /** Staff calls the next waiting patient. Returns the entry or null if nobody is waiting. */
    public function callNext(int $staffId): ?array
    {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare(
                "SELECT * FROM queue_entries
                  WHERE queue_date=? AND status='waiting'
                  ORDER BY is_emergency DESC, queue_number ASC LIMIT 1 FOR UPDATE"
            );
            $st->execute([date('Y-m-d')]);
            $next = $st->fetch();
            if (!$next) { $this->db->commit(); return null; }

            $this->db->prepare(
                "UPDATE queue_entries SET status='called', called_at=NOW(), handled_by=? WHERE queue_id=?"
            )->execute([$staffId, $next['queue_id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        $this->notify((int)$next['queue_id'], 'your_turn',
            "Clinic: it is your turn. Queue no. {$next['queue_number']}. Please proceed to the consulting room.");
        $this->notifyUpcoming();
        return $next;
    }

    public function markServed(int $queueId): ?bool
    {
        if (!$this->finish($queueId, 'served', 'completed')) return null;
        return $this->sendPatientReportLink($queueId);
    }

    public function markNoShow(int $queueId): bool { return $this->finish($queueId, 'no_show', 'no_show'); }

    public function setEmergency(int $queueId, bool $flag): bool
    {
        $st = $this->db->prepare("UPDATE queue_entries SET is_emergency=? WHERE queue_id=? AND status='waiting' AND is_emergency<>?");
        $st->execute([$flag ? 1 : 0, $queueId, $flag ? 1 : 0]);
        return $st->rowCount() > 0;
    }

    /** Today's active queue (waiting + called) with patient and service details, in calling order. */
    public function todayQueue(): array
    {
        $st = $this->db->prepare(
            "SELECT q.*, p.full_name, p.phone, s.service_name
               FROM queue_entries q
               JOIN appointments a ON a.appointment_id = q.appointment_id
               JOIN patients p     ON p.patient_id = a.patient_id
               JOIN services s     ON s.service_id = a.service_id
              WHERE q.queue_date=? AND q.status IN ('waiting','called')"
        );
        $st->execute([date('Y-m-d')]);
        $rows = $st->fetchAll();
        $waiting = self::sortQueue(array_filter($rows, fn($r) => $r['status'] === 'waiting'));
        $called  = array_filter($rows, fn($r) => $r['status'] === 'called');
        return ['called' => array_values($called), 'waiting' => array_values($waiting)];
    }

    // ---------- Internals ----------

    private function finish(int $queueId, string $queueStatus, string $apptStatus): bool
    {
        $this->db->beginTransaction();
        try {
            $updated = $this->db->prepare(
                "UPDATE queue_entries SET status=?, served_at=NOW() WHERE queue_id=? AND status IN ('waiting','called')"
            );
            $updated->execute([$queueStatus, $queueId]);
            if ($updated->rowCount() === 0) {
                $this->db->commit();
                return false;
            }

            $this->db->prepare(
                "UPDATE appointments SET status=? WHERE appointment_id=(SELECT appointment_id FROM queue_entries WHERE queue_id=?)"
            )->execute([$apptStatus, $queueId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function sendPatientReportLink(int $queueId): bool
    {
        if (!$this->sms || $this->publicUrl === '') return false;

        $st = $this->db->prepare(
            'SELECT p.patient_id, p.phone FROM queue_entries q
             JOIN appointments a ON a.appointment_id=q.appointment_id
             JOIN patients p ON p.patient_id=a.patient_id
             WHERE q.queue_id=?'
        );
        $st->execute([$queueId]);
        $patient = $st->fetch();
        if (!$patient) return false;

        $token = bin2hex(random_bytes(24));
        $expiresAt = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');
        $this->db->exec('DELETE FROM patient_report_links WHERE expires_at<=NOW()');
        $insert = $this->db->prepare(
            'INSERT INTO patient_report_links (patient_id, token_hash, expires_at) VALUES (?,?,?)'
        );
        $insert->execute([(int)$patient['patient_id'], hash('sha256', $token), $expiresAt]);

        $url = rtrim($this->publicUrl, '/') . '/staff/patient_report.php?token=' . rawurlencode($token);
        $message = "Clinic: your visit report is ready. Open and print/save as PDF within 7 days: $url";
        return $this->sms->send((int)$patient['patient_id'], $patient['phone'], 'report_link', $message, $queueId);
    }

    /** Tell the patient who is now 3rd in line (once). */
    private function notifyUpcoming(): void
    {
        $waiting = $this->todayQueue()['waiting'];
        if (count($waiting) < 3) return;
        $third = $waiting[2];

        $chk = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE queue_id=? AND type='queue_update' AND message LIKE '%3rd%'");
        $chk->execute([$third['queue_id']]);
        if ((int)$chk->fetchColumn() > 0) return;

        $this->notify((int)$third['queue_id'], 'queue_update',
            "Clinic: you are 3rd in line (queue no. {$third['queue_number']}). Please be ready.");
    }

    private function notify(int $queueId, string $type, string $message): void
    {
        if (!$this->sms) return;
        $st = $this->db->prepare(
            "SELECT p.patient_id, p.phone FROM queue_entries q
               JOIN appointments a ON a.appointment_id = q.appointment_id
               JOIN patients p ON p.patient_id = a.patient_id
              WHERE q.queue_id=?"
        );
        $st->execute([$queueId]);
        if ($p = $st->fetch()) {
            $this->sms->send((int)$p['patient_id'], $p['phone'], $type, $message, $queueId);
        }
    }
}