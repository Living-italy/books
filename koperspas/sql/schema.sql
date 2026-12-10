-- Koperspas Italië: databaseschema (MariaDB 10.3+ / MySQL 5.7+)
-- Inlezen via phpMyAdmin (DirectAdmin) of: mysql -u USER -p DB < sql/schema.sql
-- Bedragen altijd in centen. Alle tabellen utf8mb4.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email          VARCHAR(190) NOT NULL UNIQUE,
  naam           VARCHAR(190) NULL,
  taal           CHAR(2) NOT NULL DEFAULT 'nl',
  created_at     DATETIME NOT NULL,
  last_login_at  DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- payment_id koppelt de pas aan de betaling. UNIQUE: één betaling geeft nooit twee passen,
-- ook niet als de webhook twee keer tegelijk binnenkomt.
CREATE TABLE IF NOT EXISTS passes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  payment_id  INT UNSIGNED NULL UNIQUE,
  type        ENUM('oprichter','standaard','boek','verlenging') NOT NULL,
  prijs_cent  INT UNSIGNED NOT NULL,
  start_at    DATETIME NOT NULL,
  eind_at     DATETIME NOT NULL,
  status      ENUM('actief','verlopen','terugbetaald') NOT NULL DEFAULT 'actief',
  KEY (user_id),
  CONSTRAINT fk_passes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- status: de Mollie-status (open, pending, authorized, paid, failed, canceled, expired)
-- of 'terugbetaald' als Stef dat in /beheer heeft gemarkeerd.
CREATE TABLE IF NOT EXISTS payments (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  mollie_id    VARCHAR(40) NOT NULL UNIQUE,
  bedrag_cent  INT UNSIGNED NOT NULL,
  status       VARCHAR(20) NOT NULL,
  pass_type    ENUM('oprichter','standaard','boek','verlenging') NOT NULL,
  email        VARCHAR(190) NOT NULL,
  taal         CHAR(2) NOT NULL DEFAULT 'nl',
  boekcode     VARCHAR(40) NULL,
  created_at   DATETIME NOT NULL,
  paid_at      DATETIME NULL,
  KEY (status),
  KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tokens (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  KEY (user_id),
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boekcodes (
  code         VARCHAR(40) NOT NULL PRIMARY KEY,
  max_gebruik  INT UNSIGNED NOT NULL DEFAULT 1,
  gebruikt     INT UNSIGNED NOT NULL DEFAULT 0,
  geldig_tot   DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS progress (
  user_id     INT UNSIGNED NOT NULL,
  stap_id     VARCHAR(20) NOT NULL,
  status      ENUM('open','bezig','klaar','nvt') NOT NULL DEFAULT 'open',
  updated_at  DATETIME NOT NULL,
  PRIMARY KEY (user_id, stap_id),
  CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notities (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  stap_id     VARCHAR(20) NULL,
  tekst       TEXT NOT NULL,
  updated_at  DATETIME NOT NULL,
  KEY (user_id),
  CONSTRAINT fk_notities_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tool_invoer (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  tool        VARCHAR(60) NOT NULL,
  naam        VARCHAR(190) NOT NULL,
  json        MEDIUMTEXT NOT NULL,
  updated_at  DATETIME NOT NULL,
  KEY (user_id, tool),
  CONSTRAINT fk_tool_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_gebruik (
  user_id  INT UNSIGNED NOT NULL,
  datum    DATE NOT NULL,
  aantal   INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, datum),
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chunks (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  taal       CHAR(2) NOT NULL,
  sectie_id  VARCHAR(20) NOT NULL,
  kop        VARCHAR(255) NOT NULL,
  tekst      MEDIUMTEXT NOT NULL,
  KEY (taal, sectie_id),
  FULLTEXT KEY ft_chunks (kop, tekst)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hulptabel voor rate limiting (bestellen, inloggen beheer, later magic links).
CREATE TABLE IF NOT EXISTS pogingen (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  soort       VARCHAR(30) NOT NULL,
  sleutel     CHAR(64) NOT NULL,
  created_at  DATETIME NOT NULL,
  KEY (soort, sleutel, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
