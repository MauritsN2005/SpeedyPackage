-- Oefengegevens voor een demo van SpeedyPackage met MySQL of MariaDB.
-- Ik importeer dit één keer in de oefendatabase nadat 01_schema.sql erin staat.
SET NAMES utf8mb4;
SET SESSION foreign_key_checks = 1;
SET SESSION time_zone = '+00:00';

-- De tijdelijke tabel houdt de demoaccounts tijdens deze import bij elkaar.
CREATE TEMPORARY TABLE demo_parcels (
    id BIGINT UNSIGNED PRIMARY KEY,
    tracking_code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(254) COLLATE utf8mb4_unicode_ci NOT NULL,
    recipient_name VARCHAR(120) NOT NULL,
    street VARCHAR(255) NOT NULL,
    house_number VARCHAR(32) NOT NULL,
    postcode VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    city VARCHAR(120) NOT NULL,
    region_code VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    final_stage TINYINT UNSIGNED NOT NULL,
    courier_id BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

START TRANSACTION;

-- Voor de zes oefenaccounts gebruik ik de opgeslagen wachtwoordhashes uit de oefenset.
INSERT INTO users (id, name, email, email_verified_at, password, `role`, region_code) VALUES
    (1, 'Noor van Dijk', 'noor@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$EWItqn8mbMgHLOFVKRMe7u5L8FcFel861C/ZBcveBNQhmxNvAOkku', 'customer', NULL),
    (2, 'Sam de Boer', 'sam@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$qeuU5Lcpbgf8n/.4ovvvxOlACdMXA5KIegT.tnbENQ1brwV9UKlAC', 'customer', NULL),
    (3, 'Mila Bakker', 'mila@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$ajbUCU3GcBbfJd7XQZoDHObR8SVy3bu/qOlD6W4hNdxfGHfZNx7NO', 'depot', NULL),
    (4, 'Daan Smit', 'daan@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$lRGUZtaxaiOMtsss6mMKWOkbmid9Uni0pKvSENCourgOte6vi6qwC', 'courier', 'UT'),
    (5, 'Yara Visser', 'yara@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$rm4DDL9lVlYxy63Wk.Rz/eVdLPXFusZlIdZ/rHHLg8gexgb7aD8Hy', 'courier', 'NH'),
    (6, 'Alex Meijer', 'alex@example.test', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY),
     '$2y$12$fDETNODoYvtWlTbL1EFOs.KJtnWxeVynNjQrFixOP5H4J4u1cDyFm', 'admin', NULL);

UPDATE users SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 DAY), updated_at = email_verified_at
WHERE id BETWEEN 1 AND 6;

INSERT INTO demo_parcels VALUES
    (101, 'SP00000000000001', 1, 'robin@example.test', 'Robin Vos',
     'Voorbeeldstraat', '12 B', '3511AA', 'Utrecht', 'UT', 1, NULL),
    (102, 'SP00000000000002', 2, 'noor@example.test', 'Noor van Dijk',
     'Pakketlaan', '8', '3811AA', 'Amersfoort', 'UT', 2, NULL),
    (103, 'SP00000000000003', 1, 'sam@example.test', 'Sam de Boer',
     'Sorteerplein', '3', '2011AA', 'Haarlem', 'NH', 3, NULL),
    (104, 'SP00000000000004', 1, 'sam@example.test', 'Sam de Boer',
     'Voorbeeldstraat', '24 A', '3511AB', 'Utrecht', 'UT', 4, 4),
    (105, 'SP00000000000005', 2, 'noor@example.test', 'Noor van Dijk',
     'Pakketlaan', '8', '3811AA', 'Amersfoort', 'UT', 5, 4),
    (106, 'SP00000000000006', 1, 'sam@example.test', 'Sam de Boer',
     'Sorteerplein', '3', '2011AA', 'Haarlem', 'NH', 5, 5),
    (107, 'SP00000000000007', 1, 'sam@example.test', 'Sam de Boer',
     'Testkade', '17', '1811AA', 'Alkmaar', 'NH', 4, 5);

-- Dit zijn fictieve zendingen. De database zet bij elke nieuwe zending Aangemeld in de tijdlijn.
INSERT INTO parcels (
    id, tracking_code, sender_user_id, sender_name, sender_street, sender_house_number,
    sender_postcode, sender_city, recipient_name, recipient_email, recipient_street,
    recipient_house_number, recipient_postcode, recipient_city, region_code, created_at
)
SELECT d.id, d.tracking_code, u.id, u.name,
       CASE u.id WHEN 1 THEN 'Pakketlaan' ELSE 'Sorteerplein' END,
       CASE u.id WHEN 1 THEN '8' ELSE '3' END,
       CASE u.id WHEN 1 THEN '3811AA' ELSE '2011AA' END,
       CASE u.id WHEN 1 THEN 'Amersfoort' ELSE 'Haarlem' END,
       d.recipient_name, d.recipient_email, d.street, d.house_number, d.postcode,
       d.city, d.region_code, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)
FROM demo_parcels AS d JOIN users AS u ON u.id = d.sender_id;

INSERT INTO parcel_recipients (parcel_id, user_id, linked_at)
SELECT d.id, u.id, p.created_at FROM demo_parcels AS d
JOIN parcels AS p ON p.id = d.id JOIN users AS u ON u.email = d.recipient_email
WHERE u.email_verified_at IS NOT NULL;

-- Ik zet de oefenstappen in dezelfde volgorde als in de app, zodat de databasecontroles ook hier gelden.
INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, created_at)
SELECT d.id, 2, 3, CASE d.id WHEN 102 THEN 'handmatig' ELSE 'qr' END,
       'Distributiecentrum', DATE_ADD(p.created_at, INTERVAL 1 HOUR)
FROM demo_parcels AS d JOIN parcels AS p ON p.id = d.id WHERE d.final_stage >= 2;

INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, created_at)
SELECT d.id, 3, 3, 'web', r.sorting_bin, DATE_ADD(p.created_at, INTERVAL 2 HOUR)
FROM demo_parcels AS d JOIN parcels AS p ON p.id = d.id
JOIN regions AS r ON r.code = p.region_code WHERE d.final_stage >= 3;

INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, courier_id, created_at)
SELECT d.id, 4, 3, 'web', r.name, d.courier_id, DATE_ADD(p.created_at, INTERVAL 3 HOUR)
FROM demo_parcels AS d JOIN parcels AS p ON p.id = d.id
JOIN regions AS r ON r.code = p.region_code WHERE d.final_stage >= 4;

INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, created_at)
SELECT d.id, 5, d.courier_id, 'qr', p.recipient_city, DATE_ADD(p.created_at, INTERVAL 4 HOUR)
FROM demo_parcels AS d JOIN parcels AS p ON p.id = d.id WHERE d.final_stage = 5;

-- Ik gebruik één pakket dat al geëxporteerd is en één pakket dat nog klaarstaat voor facturatie.
INSERT INTO billing_clients (id, name) VALUES (1, 'Oefenfacturatie');
INSERT INTO billing_exports (id, billing_client_id, request_key)
VALUES (1, 1, 'oefenexport-eerste-aanvraag');
INSERT INTO billing_export_items (parcel_id, export_id) VALUES (106, 1);

-- De demoafsluitingen hebben herkenbare tijden rond de import, zodat ik ze meteen in het overzicht kan terugvinden.
INSERT INTO traffic_sources (code, name, last_success_at)
VALUES ('demo', 'Oefendata verkeer', CURRENT_TIMESTAMP);

INSERT INTO traffic_notices (
    id, source_code, external_id, kind, road, location_label, description,
    delay_minutes, starts_at, ends_at, source_updated_at, last_seen_at, is_active
) VALUES
    (1, 'demo', 'oefen-afsluiting', 'afsluiting', 'A2', 'Holendrecht richting Abcoude',
     'Oefenmelding: rijbaan dicht richting Utrecht.', 15,
     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 12 HOUR), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, 1),
    (2, 'demo', 'oefen-werk', 'werkzaamheden', 'N201', 'Bij Aalsmeer',
     'Oefenmelding: werkzaamheden aan de rijbaan.', NULL,
     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 HOUR), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 18 HOUR), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, 1),
    (3, 'demo', 'oefen-voorbij', 'file', 'A12', 'Bij Utrecht',
     'Oefenmelding: de file is opgelost.', 0,
     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 HOUR), DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, 0);

INSERT INTO traffic_notice_regions (notice_id, region_code) VALUES
    (1, 'UT'), (1, 'NH'), (2, 'NH'), (3, 'UT');

DROP TEMPORARY TABLE demo_parcels;
COMMIT;
