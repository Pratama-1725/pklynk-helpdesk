-- =====================================================================
-- PKLynk Helpdesk - Skema Database (MySQL 8 / MariaDB 10.4+)
-- Cara impor: phpMyAdmin > Import, atau
--   mysql -u root -p < pklynk_helpdesk.sql
-- Akun demo: lihat bagian SEED di bawah (password semua akun: Pklynk@2026)
-- Seluruh data seed adalah DATA DUMMY untuk keperluan pengembangan.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS pklynk_helpdesk
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pklynk_helpdesk;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs, notifications, attachments, ticket_status_logs,
  ticket_replies, tickets, priority_sla, categories, interactions, contacts,
  mentor_profiles, teacher_profiles, student_profiles, companies, majors,
  users, roles;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. ROLES & USERS
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id          TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name        VARCHAR(30)  NOT NULL UNIQUE,   -- admin | teacher | student | mentor
  label       VARCHAR(60)  NOT NULL,
  description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE users (
  id            INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  role_id       TINYINT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,        -- hasil password_hash() PHP
  phone         VARCHAR(25)  NULL,
  avatar        VARCHAR(255) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME     NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
  INDEX idx_users_role (role_id),
  INDEX idx_users_active (is_active)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. MASTER: JURUSAN & DUDI
-- ---------------------------------------------------------------------
CREATE TABLE majors (
  id   SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  code VARCHAR(10)  NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE companies (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name           VARCHAR(150) NOT NULL,
  industry_field VARCHAR(100) NULL,
  address        VARCHAR(255) NULL,
  city           VARCHAR(80)  NULL,
  contact_person VARCHAR(120) NULL,
  phone          VARCHAR(25)  NULL,
  email          VARCHAR(120) NULL,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_companies_name (name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. PROFIL PER ROLE
-- ---------------------------------------------------------------------
CREATE TABLE teacher_profiles (
  user_id INT UNSIGNED PRIMARY KEY,
  nip     VARCHAR(30) NULL,
  major_id SMALLINT UNSIGNED NULL,
  CONSTRAINT fk_tp_user  FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tp_major FOREIGN KEY (major_id) REFERENCES majors(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE mentor_profiles (
  user_id    INT UNSIGNED PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  position   VARCHAR(100) NULL,
  CONSTRAINT fk_mp_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_mp_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE student_profiles (
  user_id    INT UNSIGNED PRIMARY KEY,
  nis        VARCHAR(20)  NOT NULL UNIQUE,
  class_name VARCHAR(30)  NULL,
  major_id   SMALLINT UNSIGNED NULL,
  company_id INT UNSIGNED NULL,               -- tempat PKL
  teacher_id INT UNSIGNED NULL,               -- guru pembimbing (users.id)
  mentor_id  INT UNSIGNED NULL,               -- pembimbing industri (users.id)
  pkl_start  DATE NULL,
  pkl_end    DATE NULL,
  CONSTRAINT fk_sp_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_major   FOREIGN KEY (major_id)   REFERENCES majors(id)    ON DELETE SET NULL,
  CONSTRAINT fk_sp_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL,
  CONSTRAINT fk_sp_teacher FOREIGN KEY (teacher_id) REFERENCES users(id)     ON DELETE SET NULL,
  CONSTRAINT fk_sp_mentor  FOREIGN KEY (mentor_id)  REFERENCES users(id)     ON DELETE SET NULL,
  INDEX idx_sp_teacher (teacher_id),
  INDEX idx_sp_company (company_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. KATEGORI & SLA
-- ---------------------------------------------------------------------
CREATE TABLE categories (
  id               SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name             VARCHAR(80)  NOT NULL UNIQUE,
  description      VARCHAR(255) NULL,
  default_priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  is_active        TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE priority_sla (
  priority       ENUM('low','medium','high','urgent') PRIMARY KEY,
  response_hours SMALLINT UNSIGNED NOT NULL,   -- batas respons pertama
  resolve_hours  SMALLINT UNSIGNED NOT NULL    -- batas penyelesaian
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. TIKET
-- ---------------------------------------------------------------------
CREATE TABLE tickets (
  id                INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ticket_no         VARCHAR(20)  NOT NULL UNIQUE,      -- contoh: TKT-20261113-0001
  subject           VARCHAR(200) NOT NULL,
  description       TEXT         NOT NULL,
  category_id       SMALLINT UNSIGNED NOT NULL,
  priority          ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  status            ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  requester_id      INT UNSIGNED NOT NULL,             -- pembuat tiket
  student_id        INT UNSIGNED NULL,                 -- siswa terkait (users.id)
  company_id        INT UNSIGNED NULL,                 -- DUDI terkait
  assigned_to       INT UNSIGNED NULL,                 -- penangani (guru/admin)
  first_response_at DATETIME NULL,
  due_at            DATETIME NULL,                     -- batas SLA penyelesaian
  resolved_at       DATETIME NULL,
  closed_at         DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_t_cat       FOREIGN KEY (category_id)  REFERENCES categories(id),
  CONSTRAINT fk_t_requester FOREIGN KEY (requester_id) REFERENCES users(id),
  CONSTRAINT fk_t_student   FOREIGN KEY (student_id)   REFERENCES users(id)     ON DELETE SET NULL,
  CONSTRAINT fk_t_company   FOREIGN KEY (company_id)   REFERENCES companies(id) ON DELETE SET NULL,
  CONSTRAINT fk_t_assigned  FOREIGN KEY (assigned_to)  REFERENCES users(id)     ON DELETE SET NULL,
  INDEX idx_t_status   (status),
  INDEX idx_t_priority (priority),
  INDEX idx_t_requester(requester_id),
  INDEX idx_t_assigned (assigned_to),
  INDEX idx_t_student  (student_id),
  INDEX idx_t_created  (created_at),
  FULLTEXT INDEX ft_t_search (subject, description)
) ENGINE=InnoDB;

CREATE TABLE ticket_replies (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ticket_id   INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  message     TEXT NOT NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,           -- catatan internal (tidak tampil ke siswa/DUDI)
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tr_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tr_user   FOREIGN KEY (user_id)   REFERENCES users(id),
  INDEX idx_tr_ticket (ticket_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE ticket_status_logs (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ticket_id  INT UNSIGNED NOT NULL,
  old_status ENUM('open','in_progress','resolved','closed') NULL,
  new_status ENUM('open','in_progress','resolved','closed') NOT NULL,
  changed_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tsl_ticket FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tsl_user   FOREIGN KEY (changed_by) REFERENCES users(id),
  INDEX idx_tsl_ticket (ticket_id)
) ENGINE=InnoDB;

CREATE TABLE attachments (
  id            INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  ticket_id     INT UNSIGNED NOT NULL,
  reply_id      INT UNSIGNED NULL,
  uploaded_by   INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   VARCHAR(255) NOT NULL UNIQUE,          -- nama acak di folder uploads/
  mime_type     VARCHAR(100) NOT NULL,
  file_size     INT UNSIGNED NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_a_ticket FOREIGN KEY (ticket_id)   REFERENCES tickets(id)        ON DELETE CASCADE,
  CONSTRAINT fk_a_reply  FOREIGN KEY (reply_id)    REFERENCES ticket_replies(id) ON DELETE CASCADE,
  CONSTRAINT fk_a_user   FOREIGN KEY (uploaded_by) REFERENCES users(id),
  INDEX idx_a_ticket (ticket_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. MODUL CRM: KONTAK & RIWAYAT INTERAKSI
-- ---------------------------------------------------------------------
CREATE TABLE contacts (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  contact_type ENUM('student','teacher','mentor','school','other') NOT NULL,
  user_id      INT UNSIGNED NULL,                      -- tautan ke akun (jika ada)
  company_id   INT UNSIGNED NULL,
  name         VARCHAR(120) NOT NULL,
  email        VARCHAR(120) NULL,
  phone        VARCHAR(25)  NULL,
  organization VARCHAR(150) NULL,
  position     VARCHAR(100) NULL,
  notes        TEXT NULL,
  created_by   INT UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_c_user    FOREIGN KEY (user_id)    REFERENCES users(id)     ON DELETE SET NULL,
  CONSTRAINT fk_c_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL,
  CONSTRAINT fk_c_creator FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_c_type (contact_type),
  INDEX idx_c_name (name)
) ENGINE=InnoDB;

CREATE TABLE interactions (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  contact_id     INT UNSIGNED NOT NULL,
  ticket_id      INT UNSIGNED NULL,
  type           ENUM('call','whatsapp','email','visit','meeting','note') NOT NULL,
  subject        VARCHAR(200) NOT NULL,
  notes          TEXT NULL,
  interaction_at DATETIME NOT NULL,
  created_by     INT UNSIGNED NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_i_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE,
  CONSTRAINT fk_i_ticket  FOREIGN KEY (ticket_id)  REFERENCES tickets(id)  ON DELETE SET NULL,
  CONSTRAINT fk_i_creator FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_i_contact (contact_id, interaction_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. NOTIFIKASI & LOG AKTIVITAS
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  ticket_id  INT UNSIGNED NULL,
  type       ENUM('new_ticket','new_reply','status_changed','assigned','sla_warning') NOT NULL,
  message    VARCHAR(255) NOT NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_n_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_n_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  INDEX idx_n_user_read (user_id, is_read, created_at)
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id         BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(60)  NOT NULL,                    -- login, logout, ticket_create, dll.
  detail     VARCHAR(255) NULL,
  ip_address VARCHAR(45)  NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_al_user (user_id, created_at)
) ENGINE=InnoDB;

-- =====================================================================
-- SEED (DATA DUMMY)
-- Password semua akun: Pklynk@2026
-- =====================================================================
SET @pw = '$2b$10$z9V4Ee6Q/9a5O/majFUR5Oz1c1UzQO80qV6/ZmJTuPOpPvSzoU4ha';

INSERT INTO roles (id, name, label, description) VALUES
 (1,'admin',  'Admin / Hubin',        'Mengelola seluruh sistem, user, kategori, dan laporan'),
 (2,'teacher','Guru Pembimbing',      'Menangani tiket siswa bimbingan'),
 (3,'student','Siswa',                'Membuat dan memantau tiket PKL'),
 (4,'mentor', 'Pembimbing Industri',  'Perwakilan DUDI yang membimbing siswa PKL');

INSERT INTO majors (id, code, name) VALUES
 (1,'TKI','Teknik Kimia Industri'),
 (2,'TJKT','Teknik Jaringan Komputer dan Telekomunikasi'),
 (3,'AKL','Akuntansi dan Keuangan Lembaga');

INSERT INTO companies (id, name, industry_field, address, city, contact_person, phone, email) VALUES
 (1,'PT Juahn Indonesia','Industri Kimia','Kawasan Industri (dummy)','Indramayu','Bpk. Hendra','081200000001','hrd@juahn.example'),
 (2,'CV Nusantara Net','Jaringan & Telekomunikasi','Jl. Contoh No. 10','Indramayu','Ibu Ratna','081200000002','info@nusantaranet.example'),
 (3,'KJKS Mitra Sejahtera','Keuangan','Jl. Raya Contoh No. 5','Indramayu','Bpk. Dedi','081200000003','admin@mitrasejahtera.example');

INSERT INTO users (id, role_id, name, username, email, password_hash, phone) VALUES
 (1,1,'Admin Hubin',       'admin',    'admin@pklynk.test',    @pw,'081300000001'),
 (2,2,'Siti Aminah, S.Pd.','guru.siti','siti@pklynk.test',     @pw,'081300000002'),
 (3,2,'Budi Santoso, S.T.','guru.budi','budi@pklynk.test',     @pw,'081300000003'),
 (4,4,'Hendra Wijaya',     'mentor.hendra','hendra@juahn.example', @pw,'081200000011'),
 (5,4,'Ratna Dewi',        'mentor.ratna', 'ratna@nusantaranet.example', @pw,'081200000012'),
 (6,3,'Andi Pratama',      'siswa.andi','andi@pklynk.test',    @pw,'081400000001'),
 (7,3,'Nadia Putri',       'siswa.nadia','nadia@pklynk.test',  @pw,'081400000002'),
 (8,3,'Rizky Maulana',     'siswa.rizky','rizky@pklynk.test',  @pw,'081400000003');

INSERT INTO teacher_profiles (user_id, nip, major_id) VALUES (2,'198000000000000001',1),(3,'198500000000000002',2);
INSERT INTO mentor_profiles  (user_id, company_id, position) VALUES (4,1,'Supervisor Quality'),(5,2,'Network Engineer');
INSERT INTO student_profiles (user_id, nis, class_name, major_id, company_id, teacher_id, mentor_id, pkl_start, pkl_end) VALUES
 (6,'2425001','XI TKI 1', 1,1,2,4,'2026-07-01','2026-12-31'),
 (7,'2425002','XI TKI 1', 1,1,2,4,'2026-07-01','2026-12-31'),
 (8,'2425003','XI TJKT 2',2,2,3,5,'2026-07-01','2026-12-31');

INSERT INTO categories (id, name, description, default_priority) VALUES
 (1,'Penempatan PKL',      'Masalah atau permintaan perubahan tempat PKL','medium'),
 (2,'Absensi / Jurnal',    'Kendala pengisian absensi dan jurnal harian','low'),
 (3,'Konflik dengan DUDI', 'Masalah hubungan atau perlakuan di tempat PKL','high'),
 (4,'Penilaian',           'Pertanyaan dan kendala penilaian PKL','medium'),
 (5,'Kendala Teknis',      'Masalah akses atau penggunaan sistem PKLynk','medium'),
 (6,'Keselamatan & Darurat','Kecelakaan kerja atau kondisi darurat','urgent');

INSERT INTO priority_sla (priority, response_hours, resolve_hours) VALUES
 ('low',24,120),('medium',12,72),('high',4,24),('urgent',1,8);

INSERT INTO tickets (id, ticket_no, subject, description, category_id, priority, status,
                     requester_id, student_id, company_id, assigned_to, first_response_at, due_at, created_at) VALUES
 (1,'TKT-20261110-0001','Jurnal harian tidak bisa disimpan','Saat menyimpan jurnal tanggal 9 November muncul pesan error.',5,'medium','in_progress',6,6,1,2,'2026-11-10 09:30:00','2026-11-13 08:00:00','2026-11-10 08:00:00'),
 (2,'TKT-20261111-0002','Ingin pindah divisi di tempat PKL','Saya ingin pindah ke bagian lain karena tugas saat ini tidak sesuai jurusan.',1,'medium','open',7,7,1,NULL,NULL,'2026-11-14 10:00:00','2026-11-11 10:00:00'),
 (3,'TKT-20261112-0003','Jam kerja melebihi ketentuan','Beberapa hari terakhir pulang lebih dari jam 19.00 tanpa pemberitahuan.',3,'high','open',8,8,2,3,NULL,'2026-11-13 14:00:00','2026-11-12 14:00:00'),
 (4,'TKT-20261105-0004','Format nilai akhir PKL','Pembimbing industri menanyakan format penilaian akhir.',4,'low','resolved',4,NULL,1,2,'2026-11-05 11:00:00','2026-11-10 09:00:00','2026-11-05 09:00:00');

INSERT INTO ticket_replies (ticket_id, user_id, message, is_internal, created_at) VALUES
 (1,2,'Terima kasih laporannya. Sedang kami cek, mohon kirim tangkapan layar error.',0,'2026-11-10 09:30:00'),
 (1,6,'Baik Bu, tangkapan layar saya lampirkan.',0,'2026-11-10 10:15:00'),
 (1,2,'Catatan internal: cek batas ukuran file di server.',1,'2026-11-10 10:30:00'),
 (4,2,'Format penilaian sudah dikirim lewat email. Mohon konfirmasi.',0,'2026-11-05 11:00:00');

UPDATE tickets SET resolved_at='2026-11-06 13:00:00' WHERE id=4;

INSERT INTO ticket_status_logs (ticket_id, old_status, new_status, changed_by, created_at) VALUES
 (1,NULL,'open',6,'2026-11-10 08:00:00'),(1,'open','in_progress',2,'2026-11-10 09:30:00'),
 (2,NULL,'open',7,'2026-11-11 10:00:00'),(3,NULL,'open',8,'2026-11-12 14:00:00'),
 (4,NULL,'open',4,'2026-11-05 09:00:00'),(4,'open','in_progress',2,'2026-11-05 11:00:00'),(4,'in_progress','resolved',2,'2026-11-06 13:00:00');

INSERT INTO contacts (id, contact_type, user_id, company_id, name, email, phone, organization, position, notes, created_by) VALUES
 (1,'mentor',4,1,'Hendra Wijaya','hendra@juahn.example','081200000011','PT Juahn Indonesia','Supervisor Quality','Kontak utama untuk siswa TKI',1),
 (2,'mentor',5,2,'Ratna Dewi','ratna@nusantaranet.example','081200000012','CV Nusantara Net','Network Engineer',NULL,1),
 (3,'student',6,1,'Andi Pratama','andi@pklynk.test','081400000001','SMKN 1 Kandanghaur','Siswa XI TKI 1',NULL,2);

INSERT INTO interactions (contact_id, ticket_id, type, subject, notes, interaction_at, created_by) VALUES
 (1,4,'whatsapp','Konfirmasi format penilaian','Format penilaian dikirim, menunggu konfirmasi.','2026-11-05 11:10:00',2),
 (3,1,'call','Tindak lanjut error jurnal','Siswa diminta mengirim tangkapan layar.','2026-11-10 09:40:00',2);

INSERT INTO notifications (user_id, ticket_id, type, message, is_read) VALUES
 (2,2,'new_ticket','Tiket baru TKT-20261111-0002 dari Nadia Putri',0),
 (3,3,'assigned','Anda ditugaskan pada tiket TKT-20261112-0003',0),
 (6,1,'new_reply','Balasan baru pada tiket TKT-20261110-0001',1);
