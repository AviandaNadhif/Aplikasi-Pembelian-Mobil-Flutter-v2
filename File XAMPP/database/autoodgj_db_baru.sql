-- ============================================================================
-- AutoODGJ - DATABASE BARU (instalasi dari nol)
-- phpMyAdmin > tab Import > pilih file ini > Go
--
-- PERHATIAN: file ini MENGHAPUS database autoodgj_db beserta isinya, lalu
-- membuatnya kembali dalam keadaan bersih. Jika database lama Anda masih
-- berisi data yang ingin dipertahankan, pakai autoodgj_db_upgrade.sql.
-- ============================================================================

DROP DATABASE IF EXISTS autoodgj_db;
CREATE DATABASE autoodgj_db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE autoodgj_db;

CREATE TABLE users (
  id           INT          NOT NULL AUTO_INCREMENT,
  name         VARCHAR(100) NOT NULL,
  email        VARCHAR(150) NOT NULL,
  phone        VARCHAR(20)  NOT NULL DEFAULT '',
  password     VARCHAR(255) NOT NULL DEFAULT '',  -- hash, tidak pernah dikirim ke aplikasi
  balance      BIGINT       NOT NULL DEFAULT 0,
  spent        BIGINT       NOT NULL DEFAULT 0,
  profileImage LONGTEXT     NULL,
  role         ENUM('user','admin') NOT NULL DEFAULT 'user',
  googlelogin  BOOLEAN      NOT NULL DEFAULT FALSE,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE brandlist (
  id         INT         NOT NULL AUTO_INCREMENT,
  brand_name VARCHAR(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brand_name (brand_name)
) ENGINE=InnoDB;

CREATE TABLE typelist (
  id        INT         NOT NULL AUTO_INCREMENT,
  type_name VARCHAR(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_type_name (type_name)
) ENGINE=InnoDB;

CREATE TABLE cars (
  id          INT          NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  brand_id    INT          NOT NULL,
  type_id     INT          NOT NULL,
  price       BIGINT       NOT NULL DEFAULT 0,
  stock       INT          NOT NULL DEFAULT 0,
  description TEXT         NULL,
  image       LONGTEXT     NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_cars_brand FOREIGN KEY (brand_id) REFERENCES brandlist (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_cars_type FOREIGN KEY (type_id) REFERENCES typelist (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE carts (
  id         INT          NOT NULL AUTO_INCREMENT,
  userId     INT          NOT NULL,
  carId      INT          NOT NULL,
  name       VARCHAR(100) NOT NULL,
  brand      VARCHAR(50)  NOT NULL DEFAULT '',
  price      BIGINT       NOT NULL DEFAULT 0,
  qty        INT          NOT NULL DEFAULT 1,
  totalPrice BIGINT       NOT NULL DEFAULT 0,
  image      LONGTEXT     NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cart_user_car (userId, carId),
  CONSTRAINT fk_carts_user FOREIGN KEY (userId) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_carts_car FOREIGN KEY (carId) REFERENCES cars (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE transactions (
  id           INT          NOT NULL AUTO_INCREMENT,
  userId       INT          NULL,
  resi         VARCHAR(30)  NOT NULL,
  buyerName    VARCHAR(100) NOT NULL,
  buyerEmail   VARCHAR(150) NOT NULL,
  totalItem    INT          NOT NULL DEFAULT 1,
  totalPrice   BIGINT       NOT NULL DEFAULT 0,
  date         DATETIME     NOT NULL,
  itemsDetails TEXT         NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_resi (resi),
  CONSTRAINT fk_trx_user FOREIGN KEY (userId) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- Token login API. Yang disimpan hanya hash token, bukan token aslinya.
CREATE TABLE api_tokens (
  id         INT      NOT NULL AUTO_INCREMENT,
  user_id    INT      NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_token_hash (token_hash),
  KEY idx_token_user (user_id),
  CONSTRAINT fk_token_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- Catatan login gagal, untuk membatasi tebak-tebakan password.
CREATE TABLE login_attempts (
  id         INT          NOT NULL AUTO_INCREMENT,
  email      VARCHAR(150) NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempt (email, ip, created_at)
) ENGINE=InnoDB;

-- Isi awal, sama dengan daftar bawaan di admin_page.dart
INSERT INTO brandlist (brand_name) VALUES
  ('Honda'), ('BMW'), ('Porsche'), ('Mercedes'), ('Toyota'), ('Tesla');

INSERT INTO typelist (type_name) VALUES
  ('Sports'), ('Coupe'), ('Sedan'), ('SUV'), ('MPV'), ('Electric');
