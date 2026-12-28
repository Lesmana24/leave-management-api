# Employee Leave Management System — RESTful API

RESTful API untuk sistem manajemen cuti karyawan yang dibangun dengan **Laravel 12 (PHP 8.2+)** dan **PostgreSQL 15+/18**, menerapkan **Clean Architecture (Layered Pattern)**, autentikasi hibrida (**Laravel Sanctum** + **Laravel Socialite OAuth 2.0**), **RBAC**, *soft reservation* kuota, *pessimistic locking* anti-*deadlock*, *private file streaming*, *orphan file cleanup*, dan *audit trail*.

> **Published Postman Documentation:** [https://documenter.getpostman.com/view/54412404/2sBYPzWB6J](https://documenter.getpostman.com/view/54412404/2sBYPzWB6J)  
> **OpenAPI 3.0 Specification:** [`openapi.yaml`](./openapi.yaml)

---

## 1. Tech Stack

| Komponen | Teknologi |
| :--- | :--- |
| **Runtime** | PHP 8.2+ |
| **Framework** | Laravel 12 (REST API only) |
| **Database** | PostgreSQL 15+ / 18 (native UUID PK, `CHECK` constraints, `jsonb`) |
| **Autentikasi** | Laravel Sanctum (Bearer Token) + Laravel Socialite (`stateless()` OAuth 2.0) |
| **Testing** | PHPUnit 11 (Feature & Unit Tests dengan DB terpisah `leave_management_test`) |
| **Code Style** | Laravel Pint |

---

## 2. Fitur Utama

- **Autentikasi Hibrida (Konvensional + OAuth 2.0):**
  - Registrasi & Login konvensional (Bearer Token via Laravel Sanctum).
  - OAuth 2.0 `stateless()` via Laravel Socialite (**Google & GitHub**) dengan:
    - *Auto-register* jika email belum terdaftar (`role = employee`, `password = NULL`, kuota awal 12 hari).
    - *Account linking* otomatis jika email sudah terdaftar **dan** diverifikasi oleh provider (default verifikasi GitHub diset `false` untuk keamanan).
  - Rate limiting pada endpoint autentikasi (`throttle:auth` — 10 request/menit).
- **RBAC & Anti-IDOR:**
  - `employee`: mengajukan cuti, memantau riwayat, sisa kuota, detail, lampiran, dan audit log milik sendiri.
  - `admin`: memantau seluruh pengajuan (filter `status`, `user_id`, `year`, `search`, `per_page`), menyetujui/menolak pengajuan, mengunduh lampiran, dan melihat audit log.
  - Proteksi *mass assignment*: `role`, `status`, `reviewed_by`, dan `reviewed_at` tidak dapat diinjeksi dari input client.
  - Validasi ketat pada query filter list endpoint menggunakan `ListLeaveRequestsRequest` (`422 VALIDATION_ERROR` untuk UUID/status/tahun tidak valid).
- **Aturan Bisnis Cuti & Integritas Data:**
  - Kuota **12 hari kerja/tahun** per karyawan (`annual_limit = 12`).
  - **Soft Reservation:**
    - Saat dibuat (`pending`): `pending_days += total_days`
    - Saat `approved`: `pending_days -= total_days`, `used_days += total_days`
    - Saat `rejected`: `pending_days -= total_days`
    - Invarian database (`CHECK`): `used_days >= 0 AND pending_days >= 0 AND used_days + pending_days <= annual_limit`.
  - Perhitungan durasi hanya hari kerja **Senin–Jumat inklusif** (`total_days == 0` ditolak `422 ZERO_WORKING_DAYS`).
  - Menolak pengajuan **lintas tahun** (`422 CROSS_YEAR_NOT_ALLOWED`) dan tanggal **beririsan** (`409 DATE_OVERLAP`).
  - **Immutable Final State:** status `approved`/`rejected` tidak dapat diubah ulang (`409 INVALID_STATUS_TRANSITION`).
  - `review_note` opsional saat `approve`, **wajib** saat `reject`.
- **Keamanan, Performa & Keandalan:**
  - *Pessimistic Locking* dengan urutan konsisten (`leave_quotas` lalu `leave_requests`) di dalam `DB::transaction()` untuk mencegah *race condition* dan *deadlock*.
  - Optimasi `findLockTarget()` pada alur `approve`/`reject` agar hanya memilih `id`, `user_id`, `quota_year` tanpa eager-loading berlebih sebelum lock.
  - Lampiran disimpan di disk privat (`storage/app/private/leave-attachments`) dengan nama UUID acak, disajikan melalui endpoint terautentikasi dengan header `X-Content-Type-Options: nosniff`.
  - **Orphan File Cleanup:** file yang baru diunggah otomatis dihapus di blok `catch` jika transaksi database gagal.
  - *Global JSON Exception Handler* seragam tanpa membocorkan stack trace atau pesan SQL mentah.

---

## 3. Arsitektur Sistem (Clean Architecture)

### 3.1 Alur Request Berlapis

```mermaid
flowchart LR
    Client["Client / Postman"] --> Routes["Routes & Middleware<br/>(Sanctum, Role, Throttle)"]
    Routes --> Req["FormRequest<br/>(Validation & MIME Check)"]
    Req --> Ctrl["API Controller<br/>(Thin HTTP Layer)"]
    Ctrl --> Svc["Service Layer<br/>(Business Logic, DB TX & Lock)"]
    Svc --> Repo["Repository Layer<br/>(Contracts & Eloquent)"]
    Svc --> Storage["AttachmentService<br/>(Private Disk)"]
    Repo --> DB[("PostgreSQL 15+/18")]
    Ctrl --> Res["API Resource<br/>(JSON Envelope)"]
```

### 3.2 Alur Autentikasi OAuth 2.0 (Stateless)

```mermaid
sequenceDiagram
    actor U as User / Browser / Postman
    participant API as Laravel API
    participant P as OAuth Provider (Google/GitHub)
    participant DB as PostgreSQL

    U->>API: GET /api/v1/auth/oauth/{provider}/redirect
    API-->>U: 200 JSON { provider, auth_url }
    U->>P: Login & Consent OAuth
    P-->>API: GET /api/v1/auth/oauth/{provider}/callback?code=...
    API->>P: Socialite::driver(provider)->stateless()->user()
    P-->>API: { provider_id, email, name, avatar, verified }
    API->>DB: Cek oauth_accounts / Account Linking / Auto-Register
    API-->>U: 200 JSON { user, token_type: Bearer, access_token }
```

### 3.3 State Machine & Urutan Lock Konsisten

```mermaid
stateDiagram-v2
    [*] --> pending : Employee submit (lock quota -> check overlap -> pending_days += N)
    pending --> approved : Admin approve (lock quota & request -> pending_days -= N, used_days += N)
    pending --> rejected : Admin reject + review_note (lock quota & request -> pending_days -= N)
    approved --> [*]
    rejected --> [*]
```

### 3.4 Struktur Direktori `app/`

```text
app/
├── DTO/                        # Immutable readonly DTOs
├── Enums/                      # UserRole, LeaveStatus, AuditAction
├── Exceptions/                 # DomainException & domain-specific exceptions
├── Http/
│   ├── Controllers/Api/V1/     # Health, Auth, OAuth, LeaveRequest, AdminLeave
│   ├── Middleware/             # EnsureRole
│   ├── Requests/               # FormRequests (Register, Login, Store, List, Approve, Reject)
│   └── Resources/              # API Resources (User, LeaveQuota, LeaveRequest, LeaveAuditLog)
├── Models/                     # User, OAuthAccount, LeaveQuota, LeaveRequest, LeaveAuditLog
├── Providers/                  # AppServiceProvider (rate limit), RepositoryServiceProvider
├── Repositories/
│   ├── Contracts/              # 5 Repository Interfaces
│   └── Eloquent/               # Implementasi PostgreSQL & lockForUpdate()
├── Services/                   # Auth, OAuth, Attachment, LeaveRequest, LeaveApproval
└── Support/                    # ApiResponse (JSON envelope helper)
```

---

## 4. Format JSON Envelope & Kode Error

### Respons Sukses
```json
{
  "success": true,
  "message": "OK",
  "data": {},
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1
  }
}
```
*(Field `meta` hanya muncul pada endpoint yang terpaginasi.)*

### Respons Error
```json
{
  "success": false,
  "message": "Leave request dates overlap with an existing pending or approved request.",
  "error_code": "DATE_OVERLAP"
}
```

| HTTP Status | `error_code` | Keterangan |
| :---: | :--- | :--- |
| `401` | `UNAUTHENTICATED` | Token tidak ada / tidak valid / kredensial salah |
| `403` | `FORBIDDEN` | Hak akses tidak mencukupi / pelanggaran anti-IDOR |
| `404` | `NOT_FOUND` | Data atau file lampiran tidak ditemukan |
| `409` | `DATE_OVERLAP` | Tanggal cuti beririsan dengan pengajuan `pending`/`approved` |
| `409` | `INVALID_STATUS_TRANSITION` | Mencoba mengubah status final (`approved`/`rejected`) |
| `422` | `VALIDATION_ERROR` | Input/file/query parameter tidak lolos validasi |
| `422` | `QUOTA_EXCEEDED` | Sisa kuota tahunan tidak mencukupi |
| `422` | `CROSS_YEAR_NOT_ALLOWED` | Rentang tanggal melewati batas tahun kalender |
| `422` | `ZERO_WORKING_DAYS` | Rentang tanggal hanya jatuh pada akhir pekan |
| `422` | `UNSUPPORTED_OAUTH_PROVIDER` | Provider OAuth bukan `google` atau `github` |
| `422` | `OAUTH_ERROR` | Gagal autentikasi/verifikasi email dari provider OAuth |
| `429` | `TOO_MANY_REQUESTS` | Melebihi batas rate limit endpoint auth |

---

## 5. Panduan Instalasi & Setup `.env`

### Prasyarat
- PHP 8.2+ dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `curl`
- Composer 2+
- PostgreSQL 15+ / 18

### Langkah Setup
1. **Install dependencies**
   ```bash
   composer install
   ```
2. **Buat & konfigurasi `.env`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sesuaikan konfigurasi berikut di `.env`:
   ```env
   APP_URL=http://127.0.0.1:8000
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=leave_management
   DB_USERNAME=postgres
   DB_PASSWORD=your_postgres_password

   GOOGLE_CLIENT_ID=your_google_client_id
   GOOGLE_CLIENT_SECRET=your_google_client_secret
   GOOGLE_REDIRECT_URI=http://localhost:8000/api/v1/auth/oauth/google/callback

   GITHUB_CLIENT_ID=your_github_client_id
   GITHUB_CLIENT_SECRET=your_github_client_secret
   GITHUB_REDIRECT_URI=http://localhost:8000/api/v1/auth/oauth/github/callback
   ```
   > **Tips Performa Lokal (Windows):** Gunakan `http://127.0.0.1:8000/api/v1` sebagai `baseUrl` di Postman agar tidak terkena delay resolusi IPv6 `localhost`.
3. **Buat database PostgreSQL**
   - `leave_management` (development)
   - `leave_management_test` (automated testing — sudah dikonfigurasi di `phpunit.xml`)
4. **Migrasi & Seeder**
   ```bash
   php artisan migrate:fresh --seed
   ```
5. **Jalankan server**
   ```bash
   php artisan serve --no-reload
   ```

### Akun Seeder Default
| Role | Email | Password |
| :--- | :--- | :--- |
| `admin` | `admin@example.com` | `password123` |
| `employee` | `employee@example.com` | `password123` |

---

## 6. Daftar Endpoint (`/api/v1`)

| Method | Endpoint | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/health` | Public | Health check API |
| `POST` | `/auth/register` | Public (throttled) | Registrasi akun (`role` dipaksa `employee`) |
| `POST` | `/auth/login` | Public (throttled) | Login konvensional (Employee & Admin) |
| `GET` | `/auth/oauth/{provider}/redirect` | Public (throttled) | Ambil URL login OAuth (`google`/`github`) |
| `GET` | `/auth/oauth/{provider}/callback` | Public (throttled) | Callback OAuth stateless & account linking |
| `GET` | `/auth/me` | Auth | Profil user yang sedang login |
| `POST` | `/auth/logout` | Auth | Revoke token Sanctum aktif |
| `GET` | `/me/leave-quota` | Auth | Ringkasan kuota cuti tahunan (`?year=2026`) |
| `POST` | `/leave-requests` | Employee | Ajukan cuti baru (`multipart/form-data`) |
| `GET` | `/leave-requests/my` | Employee | Daftar pengajuan cuti sendiri (+ filter & paginasi) |
| `GET` | `/leave-requests/{id}` | Owner / Admin | Detail pengajuan cuti (anti-IDOR) |
| `GET` | `/leave-requests/{id}/attachment` | Owner / Admin | Stream lampiran privat (anti-IDOR, `nosniff`) |
| `GET` | `/leave-requests/{id}/audit-logs` | Owner / Admin | Jejak audit perubahan status |
| `GET` | `/admin/leave-requests` | Admin | Daftar seluruh pengajuan (+ filter/search/paginasi) |
| `PATCH` | `/admin/leave-requests/{id}/approve` | Admin | Setujui pengajuan (`review_note` opsional) |
| `PATCH` | `/admin/leave-requests/{id}/reject` | Admin | Tolak pengajuan (`review_note` wajib) |

---

## 7. Verifikasi & Pengujian Otomatis

```bash
# Code style check
./vendor/bin/pint --test

# Jalankan seluruh Unit & Feature Tests (PostgreSQL leave_management_test)
php artisan test

# Jalankan test spesifik
php artisan test --filter=AuthAndRbacTest
php artisan test --filter=LeaveRequestTest
php artisan test --filter=LeaveApprovalTest
php artisan test --filter=WorkingDaysCalculatorTest
```

Cakupan pengujian saat ini: **25 tests (105 assertions)** mencakup:
- Registrasi (anti-injeksi `role=admin`), login, `401` unauthenticated, `403` RBAC & anti-IDOR.
- OAuth 2.0 callback (auto-register & account linking dengan email terverifikasi).
- Perhitungan hari kerja (1 hari kerja, akhir pekan, lintas akhir pekan, 2 minggu penuh).
- Pengajuan cuti valid, akhir pekan saja (`422`), lintas tahun (`422`), kuota habis (`422` + orphan file cleanup), irisan tanggal (`409` + orphan file cleanup), validasi lampiran (`422`).
- Approval admin, reject tanpa `review_note` (`422`), reject dengan `review_note` (pengembalian `pending_days`), dan *immutable final state* (`409`).

---

## 8. Screenshot & Dokumentasi Visual (`docs/screenshots/`)

Simpan screenshot pendukung di folder `docs/screenshots/` dengan nama file berikut agar langsung tampil di README ini:

### 8.1 Published Postman Documentation
![Published Postman Documentation](docs/screenshots/postman-docs.png)

### 8.2 Hasil Pengujian Otomatis (`php artisan test`)
![Automated Test Results](docs/screenshots/phpunit-pass.png)

### 8.3 Alur Employee (Submit Cuti & Soft Reservation)
![Employee Leave Request Flow](docs/screenshots/employee-submit-leave.png)

### 8.4 Alur Admin (Approve / Reject & Audit Trail)
![Admin Approval Flow](docs/screenshots/admin-approve.png)

### 8.5 Autentikasi OAuth 2.0 (Google / GitHub)
![OAuth Flow](docs/screenshots/oauth-callback.png)

### 8.6 Proteksi Keamanan (RBAC / Anti-IDOR / Validasi)
![Security & Validation](docs/screenshots/security-validation.png)
