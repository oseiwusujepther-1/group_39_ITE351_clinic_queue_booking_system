<?php
declare(strict_types=1);

function withAppointmentCapacity(PDO $db, int $serviceId, string $date, int $appointmentId, callable $save): void
{
    $db->beginTransaction();
    try {
        $service = $db->prepare('SELECT daily_capacity FROM services WHERE service_id=? AND is_active=1 FOR UPDATE');
        $service->execute([$serviceId]);
        $capacity = $service->fetchColumn();
        if ($capacity === false) throw new RuntimeException('Choose an active service.');

        $count = $db->prepare("SELECT COUNT(*) FROM appointments WHERE service_id=? AND appointment_date=? AND status<>'cancelled' AND appointment_id<>?");
        $count->execute([$serviceId, $date, $appointmentId]);
        if ((int)$count->fetchColumn() >= (int)$capacity) {
            throw new RuntimeException('That service is fully booked on this date.');
        }

        $save();
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
