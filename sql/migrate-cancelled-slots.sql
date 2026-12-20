ALTER TABLE appointments
  DROP INDEX uq_patient_slot,
  ADD COLUMN active_slot_time TIME GENERATED ALWAYS AS
    (CASE WHEN status <> 'cancelled' THEN slot_time ELSE NULL END) STORED,
  ADD UNIQUE KEY uq_patient_slot (patient_id, appointment_date, active_slot_time);
