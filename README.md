# Employee Leave Management System — RESTful API

RESTful API untuk manajemen cuti karyawan yang dibangun dengan **Laravel 12 (PHP 8.2+)** dan **PostgreSQL 15+/18**, menerapkan **Clean Architecture (Layered Pattern)**, autentikasi hibrida (**Laravel Sanctum** + **Laravel Socialite OAuth 2.0**), **RBAC**, *soft reservation* kuota, *pessimistic locking* anti-*deadlock*, *private file streaming*, dan *audit trail*.

> **Published Postman Documentation:** [https://documenter.getpostman.com/view/54412404/2sBYPzWB6J](https://documenter.getpostman.com/view/54412404/2sBYPzWB6J)  
> File spesifikasi siap import tersedia di [`openapi.yaml`](./openapi.yaml).

---

## 1. Fitur Utama

- **Autentikasi Hibrida:**
  - Registrasi & Login konvensional (Bearer Token via Laravel Sanctum).
  - OAuth 2.0 `stateless()` via Laravel Socialite (**Google & GitHub**) dengan *account linking* otomatis untuk email terverifikasi dan *auto-register* (`role = employee`, `password = NULL`).
- **RBAC & Anti-IDOR:**
  - Peran `employee`: mengajukan cuti, memantau riwayat, sisa kuota, detail & lampiran milik sendiri.
  - Peran `admin`: memantau seluruh pengajuan (filter `status`, `user_id`, `year`, `search`), menyetujui/menolak pengajuan, mengunduh lampiran & melihat audit log.
  - Proteksi *mass assignment* (`role`, `status`, `reviewed_by`, `reviewed_at` tidak dapat diinjeksi dari client).
- **Logika Bisnis Cuti & Integritas Data:**
  - Kuota **12 hari kerja/tahun** per karyawan (`annual_limit = 12`).
  - **Soft Reservation:** `pending_days` dipesan saat pengajuan dibuat, dikonversi ke `used_days` saat `approved`, dan dikembalikan saat `rejected`.
  - Perhitungan durasi hanya hari kerja **Senin–Jumat inklusif** (`total_days == 0` ditolak `422`).
  - Menolak pengajuan **lintas tahun** (`422 CROSS_YEAR_NOT_ALLOWED`) dan tanggal **beririsan** (`409 DATE_OVERLAP`).
  - **Immutable Final State:** status `approved`/`rejected` tidak dapat diubah ulang (`409 INVALID_STATUS_TRANSITION`).
  - `review_note` opsional saat `approve`, **wajib** saat `reject`.
- **Keamanan & Keandalan:**
  - *Pessimistic Locking* dengan urutan konsisten (`leave_quotas` lalu `leave_requests`) di dalam `DB::transaction()`.
  - Lampiran disimpan di disk privat (`storage/app/private/leave-attachments`) dengan nama UUID acak, disajikan melalui endpoint terautentikasi dengan header `X-Content-Type-Options: nosniff`.
  - **Orphan File Cleanup:** file yang baru diunggah otomatis dihapus jika transaksi DB gagal.
  - *Global JSON Exception Handler* seragam (`success`, `message`, `error_code`, `errors`) tanpa membocorkan stack trace/SQL.

---

## 2. Arsitektur Sistem (Clean Architecture)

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

### State Machine & Urutan Lock Konsisten

```mermaid
stateDiagram-v2
    [*] --> pending : Employee submit (lock quota -> check overlap -> pending_days += N)
    pending --> approved : Admin approve (lock quota & request -> pending_days -= N, used_days += N)
    pending --> rejected : Admin reject + review_note (lock quota & request -> pending_days -= N)
    approved --> [*]
    rejected --> [*]
```

---

## 3. Panduan Instalasi & Setup `.env`

### Prasyarat
- PHP 8.2+ dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `curl`
- Composer 2+
- PostgreSQL 15+ / 18

### Langkah Setup
1. **Install dependencies**
   ```bash
   composer install
   ```
2. **Konfigurasi `.env`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sesuaikan variabel berikut pada `.env`:
   ```env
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
3. **Migrasi & Seeder**
   ```bash
   php artisan migrate:fresh --seed
   ```
4. **Jalankan server**
   ```bash
   php artisan serve
   ```

### Akun Seeder Default
| Role | Email | Password |
| :--- | :--- | :--- |
| `admin` | `admin@example.com` | `password123` |
| `employee` | `employee@example.com` | `password123` |

---

## 4. Daftar Endpoint (`/api/v1`)

| Method | Endpoint | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/health` | Public | Health check API |
| `POST` | `/auth/register` | Public (throttled) | Registrasi akun (`role` dipaksa `employee`) |
| `POST` | `/auth/login` | Public (throttled) | Login konvensional |
| `GET` | `/auth/oauth/{provider}/redirect` | Public (throttled) | Ambil URL login OAuth (`google`/`github`) |
| `GET` | `/auth/oauth/{provider}/callback` | Public (throttled) | Callback OAuth stateless & account linking |
| `GET` | `/auth/me` | Auth | Profil user login |
| `POST` | `/auth/logout` | Auth | Revoke token Sanctum |
| `GET` | `/me/leave-quota` | Auth | Ringkasan kuota cuti tahunan |
| `POST` | `/leave-requests` | Employee | Ajukan cuti (`multipart/form-data`) |
| `GET` | `/leave-requests/my` | Employee | Daftar pengajuan cuti sendiri |
| `GET` | `/leave-requests/{id}` | Owner / Admin | Detail pengajuan cuti (anti-IDOR) |
| `GET` | `/leave-requests/{id}/attachment` | Owner / Admin | Unduh lampiran privat (anti-IDOR) |
| `GET` | `/leave-requests/{id}/audit-logs` | Owner / Admin | Jejak audit perubahan status |
| `GET` | `/admin/leave-requests` | Admin | Daftar seluruh pengajuan (+ filter/search) |
| `PATCH` | `/admin/leave-requests/{id}/approve` | Admin | Setujui pengajuan (`review_note` opsional) |
| `PATCH` | `/admin/leave-requests/{id}/reject` | Admin | Tolak pengajuan (`review_note` wajib) |

---

## 5. Verifikasi & Pengujian

```bash
# Code style check
./vendor/bin/pint --test

# Jalankan seluruh Feature Tests
php artisan test

# Jalankan test spesifik
php artisan test --filter=AuthAndRbacTest
php artisan test --filter=LeaveRequestTest
php artisan test --filter=LeaveApprovalTest
```
