# PKLynk Helpdesk: Struktur Folder & ERD

## Struktur Folder

```
pklynk-helpdesk/
├── index.php                  # redirect ke login / dashboard
├── config/
│   ├── config.php             # konstanta aplikasi (BASE_URL, upload, session)
│   └── database.php           # koneksi PDO (singleton)
├── includes/
│   ├── auth.php               # login check, role guard, session aman
│   ├── csrf.php               # token CSRF
│   ├── helpers.php            # e(), redirect(), flash(), format tanggal, paginate
│   ├── upload.php             # validasi & simpan lampiran
│   ├── header.php             # <head>, topbar
│   ├── sidebar.php            # menu dinamis per role
│   └── footer.php
├── auth/
│   ├── login.php
│   ├── logout.php
│   └── profile.php
├── dashboard/
│   └── index.php              # dashboard per role
├── tickets/
│   ├── index.php              # daftar + filter + pencarian + pagination
│   ├── create.php
│   ├── view.php               # detail + thread balasan
│   ├── reply.php              # proses balasan
│   └── update_status.php
├── crm/
│   ├── contacts.php
│   ├── contact_form.php
│   ├── contact_view.php       # profil + riwayat interaksi
│   └── interaction_save.php
├── admin/
│   ├── users.php
│   ├── user_form.php
│   ├── categories.php
│   ├── companies.php
│   └── students.php           # penempatan siswa, guru, DUDI
├── reports/
│   ├── index.php
│   └── export_csv.php
├── notifications/
│   └── index.php
├── assets/
│   ├── css/
│   │   ├── style.css          # design system: variabel, komponen
│   │   └── responsive.css
│   ├── js/
│   │   ├── app.js             # sidebar toggle, konfirmasi, filter
│   │   └── charts.js          # Chart.js dashboard
│   └── img/
├── uploads/                   # lampiran tiket (blokir eksekusi PHP via .htaccess)
│   └── .htaccess
└── database/
    └── pklynk_helpdesk.sql
```

## ERD (teks)

```
roles 1───* users
users 1───0..1 student_profiles / teacher_profiles / mentor_profiles
majors 1───* student_profiles, teacher_profiles
companies 1───* student_profiles, mentor_profiles, tickets
student_profiles *───1 users (teacher_id = guru pembimbing)
student_profiles *───1 users (mentor_id  = pembimbing industri)

categories 1───* tickets
priority_sla (priority) ── dipakai untuk menghitung tickets.due_at
users 1───* tickets (requester_id, student_id, assigned_to)
tickets 1───* ticket_replies
tickets 1───* ticket_status_logs
tickets 1───* attachments        (reply_id opsional)
tickets 1───* notifications

contacts 1───* interactions      (interactions.ticket_id opsional)
users 1───* contacts (created_by)
users 1───* notifications, activity_logs
```

## Ringkasan Tabel (17 tabel)

| Kelompok | Tabel |
|---|---|
| Akses | roles, users |
| Master | majors, companies, categories, priority_sla |
| Profil | student_profiles, teacher_profiles, mentor_profiles |
| Helpdesk | tickets, ticket_replies, ticket_status_logs, attachments |
| CRM | contacts, interactions |
| Sistem | notifications, activity_logs |

## Catatan Desain

- Status tiket: `open`, `in_progress`, `resolved`, `closed`. Setiap perubahan dicatat di `ticket_status_logs`.
- Prioritas: `low`, `medium`, `high`, `urgent`. Batas SLA dihitung dari `priority_sla`, disimpan di `tickets.due_at`.
- `ticket_replies.is_internal = 1` adalah catatan internal. Query untuk siswa dan DUDI wajib menyaring kolom ini.
- Hak akses data: siswa hanya melihat tiketnya sendiri; guru melihat tiket siswa bimbingannya (`student_profiles.teacher_id`); mentor melihat tiket DUDI-nya (`mentor_profiles.company_id`); admin melihat semua.
- Lampiran disimpan dengan nama acak (`stored_name`), nama asli hanya untuk tampilan.
- Seluruh data seed adalah data dummy. Password semua akun demo: `Pklynk@2026`.
