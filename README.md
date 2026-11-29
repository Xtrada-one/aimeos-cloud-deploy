# Aimeos Cloud Deploy

Deployment aplikasi e-commerce **Aimeos (Laravel)** ke **AWS** dengan pipeline **CI/CD GitHub Actions**, database terkelola **Amazon RDS**, dan monitoring **Amazon CloudWatch**.

Final Project: Cloud Engineer, From Fundamental to Deployment.

- **Aplikasi**: http://54.206.6.69
- **Admin panel**: http://54.206.6.69/admin
- **Pipeline CI/CD**: tab *Actions* pada repository ini
- **Aplikasi dasar**: [aimeos/aimeos-laravel](https://github.com/aimeos/aimeos-laravel) (MIT/LGPLv3). Deployment, CI/CD, keamanan, dan monitoring di repo ini saya tambahkan sendiri.

## Arsitektur

```
Developer --push--> GitHub (main)
                        |
                 GitHub Actions
          +-------------+--------------+
   Job 1: Lint dan cek build     Job 2: Deploy ke EC2
   (lint, unit test, docker)            | SSH (port 22 dibuka sementara
                                        | hanya untuk IP runner)
                                        v
User --HTTP--> EC2 (Docker Compose)
               - web (Nginx)
               - app x2 (PHP-FPM + Laravel)
                        | MySQL 3306 (hanya dari SG EC2)
                        v
                 Amazon RDS MySQL
                        |
        CloudWatch (log container, dashboard)
```

| Komponen | Layanan | Keterangan |
|---|---|---|
| Compute | EC2 (Ubuntu) | Docker Compose: service `web` dan `app` |
| Web server | Nginx (container `web`) | Port 80 |
| Aplikasi | PHP-FPM + Laravel/Aimeos (container `app`) | 2 replika (`--scale app=2`) |
| Database | RDS MySQL `aimeos-db` | db.t4g.micro, ap-southeast-2a, tidak publik |
| Region | ap-southeast-2 (Sydney) | |
| CI/CD | GitHub Actions | `.github/workflows/deploy.yml` |
| Monitoring | CloudWatch | Log container dan dashboard |

## CI/CD

Workflow berjalan pada setiap `push` ke `main` (perubahan file `.md` saja diabaikan).

**Job 1: Lint dan cek build**
1. Validasi `composer.json` dan `composer.lock`
2. Install dependensi, lint sintaks PHP
3. Unit test (`phpunit --testsuite Unit`)
4. Build image Docker

**Job 2: Deploy ke EC2** (setelah job 1 sukses)
1. Mengambil IP publik runner, membuka port 22 di security group **hanya untuk IP itu** (`/32`)
2. Deploy lewat SSH: `git merge --ff-only`, `docker compose up -d --build --scale app=2`, `php artisan migrate --force`
3. Healthcheck; jika gagal, **rollback otomatis** ke commit sebelumnya
4. Smoke test dari luar (HTTP ke aplikasi)
5. Menutup kembali port 22 dan menghapus kunci SSH (`if: always()`)

Secrets (GitHub Settings, Secrets): `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `EC2_HOST`, `EC2_USER`, `EC2_SSH_KEY`, `EC2_SG_ID`. Tidak ada secret di dalam kode, dan `.env` tidak di-commit.

## Keamanan

- **IAM least privilege**: user pipeline hanya boleh `AuthorizeSecurityGroupIngress` dan `RevokeSecurityGroupIngress` pada satu security group.
- **SSH tertutup secara default**: dibuka sementara per deploy hanya untuk IP runner.
- **Security group EC2**: hanya port 80 dan 443 terbuka.
- **RDS privat**: tidak dapat diakses publik, port 3306 hanya menerima koneksi dari security group EC2.
- **Production mode**: `APP_ENV=production`, `APP_DEBUG=false`.
- **Role IAM terpisah untuk EC2** (`CloudWatchAgentServerPolicy`) untuk mengirim log, tanpa access key di server.

## Monitoring

- **Log**: log container dikirim ke CloudWatch dengan driver Docker `awslogs`: grup `aimeos/web` (akses Nginx) dan `aimeos/app` (PHP/Laravel, `LOG_CHANNEL=stderr`).
- **Dashboard** CloudWatch `aimeos-monitoring`: CPU dan network EC2, CPU/koneksi/storage RDS.

![Dashboard CloudWatch](docs/dashboard.png)
![Log akses di CloudWatch](docs/cloudwatch-logs.png)

## Scaling

Layanan `app` dijalankan dengan 2 replika (`docker compose up --scale app=2`) di belakang Nginx. Bukti: dua log stream terpisah, `app-1` dan `app-2`, di grup log `aimeos/app`. Scaling vertikal dapat dilakukan dengan menaikkan tipe instance EC2 dan storage RDS.

## Keterbatasan dan rencana pengembangan

- Aplikasi memakai HTTP, HTTPS belum dipasang.
- EC2 tunggal dan RDS satu AZ: replika container tidak melindungi dari kegagalan server.
- Rollback hanya mengembalikan kode, bukan migrasi database.
- Healthcheck container hanya memeriksa PHP-FPM, belum memeriksa koneksi database. Smoke test hanya memeriksa status HTTP, belum isi halaman.
- Tidak ada volume bersama untuk session dan unggahan file antar replika.
- Pipeline memakai access key statis (alternatif lebih aman: OIDC GitHub dengan IAM role).
- Alarm CloudWatch belum dibuat.
- IP publik EC2 dapat berubah bila instance di-stop (belum memakai Elastic IP).

## Bukti

![Security group EC2](docs/security-groups.png)
![Pipeline hijau](docs/pipeline.png)

## Lisensi

Mengikuti lisensi Aimeos (MIT dan LGPLv3). Lihat `LICENSE`.
