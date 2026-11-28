-- Kittel & Kessel – Datenbankschema (MariaDB / MySQL, InnoDB, utf8mb4).
-- Alle Zeitangaben sind Ortszeit Europe/Berlin und werden von PHP gesetzt (nicht NOW()).

CREATE TABLE IF NOT EXISTS courses (
  id                    VARCHAR(64)  NOT NULL,
  workshop              VARCHAR(40)  NOT NULL,             -- 'archetypen' | 'symptomaufstellungen'
  start_at              DATETIME     NOT NULL,
  end_at                DATETIME     NULL,
  location_de           VARCHAR(200) NOT NULL,
  location_ro           VARCHAR(200) NOT NULL,
  price_eur             DECIMAL(8,2) NULL,                 -- NULL = „Preis auf Anfrage“, keine Online-Zahlung
  max_seats             TINYINT UNSIGNED NOT NULL DEFAULT 6,
  min_seats             TINYINT UNSIGNED NOT NULL DEFAULT 4,
  registration_deadline DATE         NOT NULL,             -- letzter Anmeldetag = Tag der Entscheidung
  status                ENUM('open','confirmed','cancelled') NOT NULL DEFAULT 'open',
  decided_at            DATETIME     NULL,
  created_at            DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_courses_start (start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status:
--   pending   = Platz reserviert, Zahlung läuft. expires_at > jetzt → zählt als belegt.
--               expires_at NULL → Zahlung angestoßen, aber verzögert (z. B. SEPA) → zählt als belegt.
--   confirmed = verbindlich angemeldet (bezahlt oder ohne Online-Zahlung)
--   cancelled = abgebrochen / abgelaufen / storniert
--   refunded  = Zahlung erstattet
CREATE TABLE IF NOT EXISTS registrations (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  course_id             VARCHAR(64)  NOT NULL,
  name                  VARCHAR(200) NOT NULL,
  email                 VARCHAR(254) NOT NULL,
  phone                 VARCHAR(50)  NULL,
  message               TEXT         NULL,
  lang                  ENUM('de','ro') NOT NULL DEFAULT 'de',
  status                ENUM('pending','confirmed','cancelled','refunded') NOT NULL,
  source                ENUM('web','admin') NOT NULL DEFAULT 'web',
  created_at            DATETIME     NOT NULL,
  expires_at            DATETIME     NULL,
  confirmed_at          DATETIME     NULL,
  cancelled_at          DATETIME     NULL,
  amount_eur            DECIMAL(8,2) NULL,                 -- tatsächlich bezahlt (Stripe)
  stripe_session_id     VARCHAR(255) NULL,
  stripe_payment_intent VARCHAR(255) NULL,
  stripe_refund_id      VARCHAR(255) NULL,
  anonymized_at         DATETIME     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reg_session (stripe_session_id),
  KEY idx_reg_course_status (course_id, status),
  KEY idx_reg_expires (status, expires_at),
  CONSTRAINT fk_reg_course FOREIGN KEY (course_id) REFERENCES courses (id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bereits verarbeitete Stripe-Webhook-Events (Idempotenz: jedes Event nur einmal).
CREATE TABLE IF NOT EXISTS stripe_events (
  id          VARCHAR(255) NOT NULL,
  type        VARCHAR(100) NOT NULL,
  received_at DATETIME     NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einfaches Rate-Limiting (Formulare, Admin-Login). bucket = Hash aus Aktion + IP, keine Klar-IP.
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket CHAR(64) NOT NULL,
  hit_at DATETIME NOT NULL,
  KEY idx_rate (bucket, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
