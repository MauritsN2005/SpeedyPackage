-- Basis van SpeedyPackage voor MySQL 8.0.16 of hoger en MariaDB 10.2.6 of hoger.
-- Ik importeer dit bestand één keer via phpMyAdmin in een lege database.
-- Als het schema erin staat kan ik 02_testdata.sql toevoegen aan een oefendatabase.
SET NAMES utf8mb4;
SET SESSION foreign_key_checks = 1;
SET SESSION time_zone = '+00:00';

-- Hier leg ik de provinciecode en het sorteervak per rayon vast.
CREATE TABLE regions (
    code VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    sorting_bin VARCHAR(40) NOT NULL UNIQUE,
    CHECK (CHAR_LENGTH(code) = 2 AND code NOT REGEXP '[^A-Z]')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Hier komen de accounts met hun rol, rayon en beveiligingsstatus te staan.
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
    email_verified_at DATETIME NULL,
    password VARCHAR(255) NOT NULL,
    `role` VARCHAR(16) NOT NULL DEFAULT 'customer',
    region_code VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    two_factor_secret TEXT,
    two_factor_recovery_codes TEXT,
    two_factor_confirmed_at DATETIME NULL,
    remember_token VARCHAR(100),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (region_code) REFERENCES regions (code),
    CHECK (CHAR_LENGTH(TRIM(name)) BETWEEN 1 AND 120),
    CHECK (CHAR_LENGTH(email) BETWEEN 3 AND 254 AND CHAR_LENGTH(email) = CHAR_LENGTH(TRIM(email))),
    CHECK (CAST(`role` AS BINARY) IN ('customer', 'depot', 'courier', 'admin')),
    CHECK ((`role` = 'courier') = (region_code IS NOT NULL)),
    CHECK (is_active IN (0, 1)),
    CHECK (two_factor_confirmed_at IS NULL OR
           (two_factor_secret IS NOT NULL AND two_factor_recovery_codes IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Voor een wachtwoordreset bewaart Laravel tijdelijk een token bij het e-mailadres.
CREATE TABLE password_reset_tokens (
    email VARCHAR(254) COLLATE utf8mb4_unicode_ci PRIMARY KEY,
    token VARCHAR(255) NOT NULL,
    created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Laravel kan hier gegevens bewaren die nodig zijn zolang iemand is ingelogd.
CREATE TABLE sessions (
    id VARCHAR(255) PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    payload LONGTEXT NOT NULL,
    last_activity BIGINT NOT NULL,
    INDEX sessions_user_idx (user_id),
    INDEX sessions_activity_idx (last_activity),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- De cache bewaart tijdelijke gegevens, bijvoorbeeld antwoorden van PDOK. De tabel erna is voor sloten.
CREATE TABLE cache_entries (
    `key` VARCHAR(255) PRIMARY KEY,
    `value` LONGTEXT NOT NULL,
    expiration BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE cache_locks (
    `key` VARCHAR(255) PRIMARY KEY,
    owner VARCHAR(255) NOT NULL,
    expiration BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Ik bewaar het adres zoals het bij aanmelding was. Het etiket en de retourbon gebruiken dat opgeslagen adres.
CREATE TABLE parcels (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tracking_code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    sender_user_id BIGINT UNSIGNED NOT NULL,
    sender_name TEXT NOT NULL,
    sender_street TEXT NOT NULL,
    sender_house_number TEXT NOT NULL,
    sender_postcode VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sender_city TEXT NOT NULL,
    recipient_name TEXT NOT NULL,
    recipient_email VARCHAR(254) COLLATE utf8mb4_unicode_ci NOT NULL,
    recipient_street TEXT NOT NULL,
    recipient_house_number TEXT NOT NULL,
    recipient_postcode VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recipient_city TEXT NOT NULL,
    region_code VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX parcels_sender_idx (sender_user_id, created_at),
    INDEX parcels_email_idx (recipient_email),
    INDEX parcels_region_idx (region_code),
    FOREIGN KEY (sender_user_id) REFERENCES users (id),
    FOREIGN KEY (region_code) REFERENCES regions (code),
    CHECK (CHAR_LENGTH(tracking_code) = 16 AND
           tracking_code NOT REGEXP '[^0123456789ABCDEFGHJKMNPQRSTVWXYZ]'),
    CHECK (CHAR_LENGTH(TRIM(sender_name)) > 0),
    CHECK (CHAR_LENGTH(TRIM(sender_street)) > 0),
    CHECK (CHAR_LENGTH(TRIM(sender_house_number)) > 0),
    CHECK (CHAR_LENGTH(sender_postcode) = 6 AND sender_postcode REGEXP '^[1-9][0-9]{3}[A-Z]{2}$'),
    CHECK (CHAR_LENGTH(TRIM(sender_city)) > 0),
    CHECK (CHAR_LENGTH(TRIM(recipient_name)) > 0),
    CHECK (CHAR_LENGTH(recipient_email) BETWEEN 3 AND 254 AND
           CHAR_LENGTH(recipient_email) = CHAR_LENGTH(TRIM(recipient_email))),
    CHECK (CHAR_LENGTH(TRIM(recipient_street)) > 0),
    CHECK (CHAR_LENGTH(TRIM(recipient_house_number)) > 0),
    CHECK (CHAR_LENGTH(recipient_postcode) = 6 AND recipient_postcode REGEXP '^[1-9][0-9]{3}[A-Z]{2}$'),
    CHECK (CHAR_LENGTH(TRIM(recipient_city)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Deze koppeltabel geeft een bevestigd klantaccount toegang als ontvanger van het pakket.
CREATE TABLE parcel_recipients (
    parcel_id BIGINT UNSIGNED PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX parcel_recipients_user_idx (user_id),
    FOREIGN KEY (parcel_id) REFERENCES parcels (id),
    FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- De basisstatussen bewaren het nummer en de leesbare naam van elke hoofdstap.
CREATE TABLE parcel_statuses (
    stage TINYINT UNSIGNED PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    label VARCHAR(120) NOT NULL,
    CHECK (stage BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Per hoofdstap staat vast wie hem heeft gezet, wanneer dat gebeurde en met welke methode.
CREATE TABLE parcel_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parcel_id BIGINT UNSIGNED NOT NULL,
    stage TINYINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    method VARCHAR(20) NOT NULL,
    location_label TEXT NOT NULL,
    courier_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (parcel_id, stage),
    INDEX parcel_events_courier_idx (courier_id, parcel_id),
    INDEX parcel_events_delivered_idx (stage, parcel_id),
    FOREIGN KEY (parcel_id) REFERENCES parcels (id),
    FOREIGN KEY (stage) REFERENCES parcel_statuses (stage),
    FOREIGN KEY (actor_id) REFERENCES users (id),
    FOREIGN KEY (courier_id) REFERENCES users (id),
    CHECK (CAST(method AS BINARY) IN ('web', 'qr', 'handmatig', 'automatisch')),
    CHECK (CHAR_LENGTH(TRIM(location_label)) > 0),
    CHECK ((stage = 4) = (courier_id IS NOT NULL)),
    CHECK (stage <> 5 OR method = 'qr')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Het facturatiesysteem heeft een eigen account om pakketten via de API op te halen.
CREATE TABLE billing_clients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL UNIQUE,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Sanctum bewaart de API-tokens bij het account waar ze bij horen.
CREATE TABLE personal_access_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tokenable_type VARCHAR(255) NOT NULL,
    tokenable_id BIGINT UNSIGNED NOT NULL,
    name TEXT NOT NULL,
    token VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    abilities TEXT,
    last_used_at DATETIME NULL,
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX personal_access_tokens_owner_idx (tokenable_type, tokenable_id),
    INDEX personal_access_tokens_expiry_idx (expires_at),
    CHECK (CHAR_LENGTH(token) = 64 AND token NOT REGEXP '[^0-9a-f]')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Dezelfde aanvraagsleutel hoort bij dezelfde export van deze facturatieklant.
CREATE TABLE billing_exports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    billing_client_id BIGINT UNSIGNED NOT NULL,
    request_key VARCHAR(128) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (billing_client_id, request_key),
    FOREIGN KEY (billing_client_id) REFERENCES billing_clients (id),
    CHECK (CHAR_LENGTH(request_key) BETWEEN 1 AND 128)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- In deze tabel staan alleen afgeleverde pakketten. Elk pakket kan in één export voorkomen.
CREATE TABLE billing_export_items (
    parcel_id BIGINT UNSIGNED PRIMARY KEY,
    export_id BIGINT UNSIGNED NOT NULL,
    delivered_stage TINYINT UNSIGNED NOT NULL DEFAULT 5,
    INDEX billing_export_items_export_idx (export_id),
    FOREIGN KEY (export_id) REFERENCES billing_exports (id),
    FOREIGN KEY (parcel_id, delivered_stage) REFERENCES parcel_events (parcel_id, stage),
    CHECK (delivered_stage = 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Per verkeersbron houd ik bij waar die vandaan komt en wanneer inlezen gelukt is.
CREATE TABLE traffic_sources (
    code VARCHAR(64) PRIMARY KEY,
    name TEXT NOT NULL,
    feed_url TEXT,
    last_success_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Hier bewaar ik de ingelezen verkeersmeldingen en hun begin- en eindtijden.
CREATE TABLE traffic_notices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_code VARCHAR(64) NOT NULL,
    external_id VARCHAR(255) NOT NULL,
    kind VARCHAR(24) NOT NULL,
    road TEXT,
    location_label TEXT NOT NULL,
    description TEXT NOT NULL,
    delay_minutes INT,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    source_updated_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    UNIQUE (source_code, external_id),
    FOREIGN KEY (source_code) REFERENCES traffic_sources (code),
    CHECK (CAST(kind AS BINARY) IN ('afsluiting', 'werkzaamheden', 'file', 'overig')),
    CHECK (delay_minutes IS NULL OR delay_minutes >= 0),
    CHECK (is_active IN (0, 1)),
    CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Een melding kan meerdere rayons raken. Deze tabel bewaart de koppelingen.
CREATE TABLE traffic_notice_regions (
    notice_id BIGINT UNSIGNED NOT NULL,
    region_code VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (notice_id, region_code),
    INDEX traffic_notice_regions_region_idx (region_code, notice_id),
    FOREIGN KEY (notice_id) REFERENCES traffic_notices (id) ON DELETE CASCADE,
    FOREIGN KEY (region_code) REFERENCES regions (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Hier ziet Laravel welke versie van het databaseschema al aanwezig is.
CREATE TABLE migrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    migration VARCHAR(255) NOT NULL UNIQUE,
    batch INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Een ontvanger kan ook na het afdrukken van het etiket aan het pakket worden gekoppeld.
DELIMITER $$
CREATE TRIGGER parcel_recipients_verify
BEFORE INSERT ON parcel_recipients FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM parcels AS p JOIN users AS u ON u.id = NEW.user_id
        WHERE p.id = NEW.parcel_id
          AND CAST(LOWER(u.email) AS BINARY) = CAST(LOWER(p.recipient_email) AS BINARY)
          AND u.email_verified_at IS NOT NULL AND u.is_active = 1
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Het account moet het e-mailadres van de ontvanger hebben bevestigd.';
    END IF;
END$$

-- De database controleert zelf ook of de status, tijd, het sorteervak en de koerier bij het pakket passen.
CREATE TRIGGER parcel_events_validate
BEFORE INSERT ON parcel_events FOR EACH ROW
BEGIN
    DECLARE lastStage TINYINT UNSIGNED;
    DECLARE lastEventTime DATETIME;

    SELECT COALESCE(MAX(e.stage), 0), MAX(e.created_at)
      INTO lastStage, lastEventTime
    FROM parcel_events AS e
    WHERE e.parcel_id = NEW.parcel_id;

    IF NEW.stage <> lastStage + 1 OR NEW.created_at < lastEventTime THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'De pakketstatus of het tijdstip sluit niet aan op de tijdlijn.';
    END IF;

    IF NEW.stage IN (2, 3, 4) AND NOT EXISTS (
        SELECT 1 FROM users AS u
        WHERE u.id = NEW.actor_id AND u.is_active = 1 AND u.`role` IN ('depot', 'admin')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Deze handeling is voor een actieve distributiemedewerker.';
    END IF;

    IF NEW.stage = 3 AND NOT EXISTS (
        SELECT 1 FROM parcels AS p JOIN regions AS r ON r.code = p.region_code
        WHERE p.id = NEW.parcel_id AND CAST(r.sorting_bin AS BINARY) = CAST(NEW.location_label AS BINARY)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dit sorteervak hoort bij een ander rayon.';
    END IF;

    IF NEW.stage = 4 AND NOT EXISTS (
        SELECT 1 FROM parcels AS p JOIN users AS u ON u.id = NEW.courier_id
        WHERE p.id = NEW.parcel_id AND u.`role` = 'courier'
          AND u.is_active = 1 AND u.region_code = p.region_code
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kies een actieve koerier uit het rayon van dit pakket.';
    END IF;

    IF NEW.stage = 5 AND NOT EXISTS (
        SELECT 1 FROM parcel_events AS e JOIN users AS u ON u.id = e.courier_id
        WHERE e.parcel_id = NEW.parcel_id AND e.stage = 4 AND u.id = NEW.actor_id
          AND u.`role` = 'courier' AND u.is_active = 1
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Alleen de toegewezen koerier kan de aflevering vastleggen.';
    END IF;
END$$
DELIMITER ;

-- Een nieuw pakket begint direct met de status Aangemeld.
CREATE TRIGGER parcels_register
AFTER INSERT ON parcels FOR EACH ROW
    INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, created_at)
    VALUES (NEW.id, 1, NEW.sender_user_id, 'web', NEW.sender_city, NEW.created_at);

-- De oorspronkelijke ontvangerkoppeling blijft staan zodat de geschiedenis te volgen is.
CREATE TRIGGER parcel_recipients_keep_link
BEFORE UPDATE ON parcel_recipients FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'De ontvanger is al aan dit pakket gekoppeld.';

-- De gegevens die op het etiket zijn gezet worden beschermd tegen wijzigen.
CREATE TRIGGER parcels_keep_label
BEFORE UPDATE ON parcels FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'De verzendgegevens op het etiket liggen vast.';

-- Eerdere tijdlijnstappen blijven in de geschiedenis staan.
CREATE TRIGGER parcel_events_keep_update
BEFORE UPDATE ON parcel_events FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Een geregistreerde pakketgebeurtenis blijft bewaard.';

CREATE TRIGGER parcel_events_keep_delete
BEFORE DELETE ON parcel_events FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Een geregistreerde pakketgebeurtenis blijft bewaard.';

-- Ik houd vast welke pakketten in een bestaande facturatie-export zaten.
CREATE TRIGGER billing_items_keep_update
BEFORE UPDATE ON billing_export_items FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Een pakket blijft bij zijn oorspronkelijke facturatie-export.';

CREATE TRIGGER billing_items_keep_delete
BEFORE DELETE ON billing_export_items FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Een pakket blijft bij zijn oorspronkelijke facturatie-export.';

CREATE VIEW parcel_overview AS
SELECT p.id AS parcel_id, p.tracking_code, p.sender_user_id, r.user_id AS recipient_user_id,
       p.region_code, d.courier_id, s.stage, s.code AS delivery_status, s.label AS status_label,
       e.location_label AS last_location, e.created_at AS status_changed_at,
       b.export_id,
       CASE WHEN b.export_id IS NOT NULL THEN 'geexporteerd'
            WHEN s.stage = 5 THEN 'klaar_voor_facturatie'
            ELSE 'niet_bezorgd' END AS billing_status
FROM parcels AS p
JOIN parcel_events AS e ON e.parcel_id = p.id AND e.stage = (
    SELECT MAX(h.stage) FROM parcel_events AS h WHERE h.parcel_id = p.id
)
JOIN parcel_statuses AS s ON s.stage = e.stage
LEFT JOIN parcel_recipients AS r ON r.parcel_id = p.id
LEFT JOIN parcel_events AS d ON d.parcel_id = p.id AND d.stage = 4
LEFT JOIN billing_export_items AS b ON b.parcel_id = p.id;

-- De vaste gegevens hieronder zijn nodig om rayons, hoofdstappen en actueel verkeer te kunnen gebruiken.
START TRANSACTION;
INSERT INTO regions (code, name, sorting_bin) VALUES
    ('DR', 'Drenthe', 'DR-01'),             ('FL', 'Flevoland', 'FL-01'),
    ('FR', 'Fryslân', 'FR-01'),             ('GE', 'Gelderland', 'GE-01'),
    ('GR', 'Groningen', 'GR-01'),           ('LI', 'Limburg', 'LI-01'),
    ('NB', 'Noord-Brabant', 'NB-01'),       ('NH', 'Noord-Holland', 'NH-01'),
    ('OV', 'Overijssel', 'OV-01'),          ('UT', 'Utrecht', 'UT-01'),
    ('ZE', 'Zeeland', 'ZE-01'),             ('ZH', 'Zuid-Holland', 'ZH-01');

INSERT INTO parcel_statuses (stage, code, label) VALUES
    (1, 'aangemeld',    'Aangemeld'),
    (2, 'binnengekomen','Binnengekomen in distributiecentrum'),
    (3, 'gesorteerd',   'Gesorteerd'),
    (4, 'onderweg',     'Onderweg met koerier'),
    (5, 'afgeleverd',   'Afgeleverd');

INSERT INTO traffic_sources (code, name, feed_url) VALUES
    ('ndw_actueel', 'NDW Actueel beeld', 'https://opendata.ndw.nu/actueel_beeld.xml.gz');

INSERT INTO migrations (migration, batch)
VALUES ('2026_11_26_000000_create_speedypackage_schema', 1);
COMMIT;
