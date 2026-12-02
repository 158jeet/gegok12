Production deployment for the school server.

Public IP: 59.90.66.12

Prerequisites: Docker Desktop with WSL2, Administrator PowerShell, a fixed LAN IP for the ERP server, and Syrotech router access.

1. Copy deploy/windows/.env.production.example to .env.school.
2. Set strong TAGORE_DB_PASSWORD and TAGORE_DB_ROOT_PASSWORD values. On first bootstrap, also set TAGORE_SCHOOL_IDS to the comma-separated IDs of only the schools that belong to Tagore Group, plus TAGORE_OWNER_EMAIL, TAGORE_OWNER_NAME and a strong one-time TAGORE_OWNER_PASSWORD (16+ characters with upper/lowercase, number and symbol). Never commit .env.school.
3. In the Syrotech router forward TCP 80 to the ERP server LAN IP:80 and TCP 443 to the ERP server LAN IP:443. Do not forward 3306, 6379, 8080, 9000 or Docker ports.
4. From the repository root run: .\deploy\windows\Server-Setup.ps1
5. The script detects the LAN IP, configures Windows Firewall, starts MySQL/Redis, migrates the database, seeds only the Tagore role/institution registry and default operational-audit templates, and creates exactly one group-wide Owner account. Production seeding uses TAGORE_SCHOOL_IDS as an explicit allowlist and does not create demo student/parent accounts. The one-time Owner password is cleared from .env.school after successful bootstrap. The script then starts Laravel and the queue worker, requests the short-lived Let's Encrypt IP certificate for 59.90.66.12 and starts HTTPS.
6. Run: .\deploy\windows\Install-TagoreServerTask.ps1 to install both the certificate-renewal task and the Laravel scheduler task. The scheduler runs the daily operational-audit generator and hourly overdue/failed-audit escalation.
7. Verify https://59.90.66.12 from an external network.

Let's Encrypt now supports publicly trusted IP-address certificates, but they are short-lived, so renewal automation is required. The first certificate request will fail if TCP 80 is not reachable from the Internet or if the router WAN address is not actually 59.90.66.12.

After HTTPS is confirmed, set the GitHub repository variable TAGORE_API_BASE_URL to https://59.90.66.12/api/ and rebuild the Parent and Teacher Android clients.

For production, configure real mail/WhatsApp/payment providers and an encrypted off-machine backup destination. Do not run the full DatabaseSeeder in production; Server-Setup.ps1 runs only the production-safe Tagore seeders and Owner bootstrap.

## Backup and restore evidence

- Create an encrypted off-machine backup with `.\\deploy\\windows\\Backup-Tagore.ps1 -RcloneRemote <configured-rclone-crypt-remote>`. The script snapshots MySQL and `storage/app`, verifies SHA-256 checksums, uploads only through an rclone `crypt` remote, and publishes a freshness manifest to the Owner health panel.
- Rehearse a restore without touching production using `.\\deploy\\windows\\Test-TagoreBackup.ps1 -ArchivePath "G:\\TagoreBackups\\tagore-backup-<timestamp>.zip" -RestoreToDisposableMySql -UpdateApplicationHealthManifest`. It verifies the archive and uploaded files, restores the SQL into a disposable MySQL container, and publishes the exact archive's restore-verification result.
- The Owner health panel marks backup/restore healthy only when the latest manifest is fresh, both hashes are present, an encrypted offsite copy is confirmed, and the exact archive has passed a recent disposable restore rehearsal. `-LocalOnly` is for controlled testing and is not considered an offsite backup.
- Never restore a backup into the live production database as part of a rehearsal.
