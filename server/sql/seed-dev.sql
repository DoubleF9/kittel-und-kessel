-- NUR für die lokale Entwicklung: dieselben Beispieltermine wie in js/courses-data.js,
-- aber mit Preisen, damit die Stripe-Zahlung getestet werden kann.
INSERT INTO courses (id, workshop, start_at, end_at, location_de, location_ro, price_eur, max_seats, min_seats, registration_deadline, status, created_at) VALUES
('archetypen-2027-01-23', 'archetypen', '2027-01-23 10:00:00', '2027-01-23 16:00:00', 'Online (Zoom)', 'Online (Zoom)', 120.00, 6, 4, '2027-01-16', 'open', '2026-11-01 12:00:00'),
('archetypen-2027-03-06', 'archetypen', '2027-03-06 10:00:00', '2027-03-06 16:00:00', 'Online (Zoom)', 'Online (Zoom)', 120.00, 6, 4, '2027-02-27', 'open', '2026-11-01 12:00:00'),
('symptomaufstellungen-2027-02-20', 'symptomaufstellungen', '2027-02-20 10:00:00', '2027-02-20 17:00:00', 'Maxstraße 24, Donaustauf', 'Maxstraße 24, Donaustauf (Germania)', 150.00, 6, 4, '2027-02-13', 'open', '2026-11-01 12:00:00'),
('symptomaufstellungen-2027-04-17', 'symptomaufstellungen', '2027-04-17 10:00:00', '2027-04-17 17:00:00', 'Maxstraße 24, Donaustauf', 'Maxstraße 24, Donaustauf (Germania)', NULL, 6, 4, '2027-04-10', 'open', '2026-11-01 12:00:00');

INSERT INTO registrations (course_id, name, email, lang, status, source, created_at, confirmed_at) VALUES
('archetypen-2027-01-23', 'Test Eins', 'eins@example.com', 'de', 'confirmed', 'admin', '2026-11-02 09:00:00', '2026-11-02 09:00:00'),
('archetypen-2027-01-23', 'Test Zwei', 'zwei@example.com', 'ro', 'confirmed', 'admin', '2026-11-03 09:00:00', '2026-11-03 09:00:00'),
('symptomaufstellungen-2027-02-20', 'Test Drei', 'drei@example.com', 'de', 'confirmed', 'admin', '2026-11-02 09:00:00', '2026-11-02 09:00:00'),
('symptomaufstellungen-2027-02-20', 'Test Vier', 'vier@example.com', 'de', 'confirmed', 'admin', '2026-11-02 09:00:00', '2026-11-02 09:00:00'),
('symptomaufstellungen-2027-02-20', 'Test Fünf', 'fuenf@example.com', 'de', 'confirmed', 'admin', '2026-11-02 09:00:00', '2026-11-02 09:00:00'),
('symptomaufstellungen-2027-02-20', 'Test Sechs', 'sechs@example.com', 'de', 'confirmed', 'admin', '2026-11-02 09:00:00', '2026-11-02 09:00:00');
