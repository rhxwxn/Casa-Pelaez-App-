# Casa Pelaez PHP Endpoints

This folder contains endpoints to support the Android app and the admin panel:

- `create_booking.php`: Creates a booking with default status `pending`.
- `get_booking_status.php`: Returns latest booking status for given service/type/date/time.
- `get_availability.php`: Lists booked times for a service/date and their statuses.
- `upload_proof.php`: Accepts a base64-encoded image, saves it, and sets status to `pending_payment`.
- `update_booking_status.php`: API to update booking status (used by app/admin tools).
- `admin_update_booking_status.php`: Admin-only script (session-auth) mapping `accepted` → `confirmed`, `rejected` → `cancelled`.

## Configuration

Edit `config.php` with your database credentials and ensure timezone is correct.

## Database Schema

You need at least these tables (adjust names to your existing schema). Newer endpoints use `service_name` and optional `event_type`:

```
CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  service_name VARCHAR(64) NOT NULL,
  event_type VARCHAR(64) NULL,
  date DATE NOT NULL,
  time VARCHAR(32) NOT NULL,
  status ENUM('pending','confirmed','cancelled','pending_payment','paid') NOT NULL DEFAULT 'pending',
  price DECIMAL(10,2) NULL,
  proof_file VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL
);

CREATE TABLE payment_proofs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
```

If your current schema differs, update the SQL in the PHP files accordingly.

Legacy schema note: if you still have `service` and `type` columns, the endpoints attempt legacy fallbacks when looking up bookings.

## Deployment

1. Upload `server/` contents to your Hostinger `public_html/` (or appropriate web root).
2. Ensure directory `uploads/proofs/` exists and is writable by the web server.
3. Secure the `uploads` directory from executing scripts. Example (Apache):

```
<Directory "/path/to/public_html/uploads">
  Options -Indexes
  AllowOverride None
</Directory>
```

For Nginx, serve files and disable script execution by not passing `.php` in `uploads`:

```
location /uploads/ {
  autoindex off;
}
```

4. Update the Android app URLs:
   - `GET_STATUS_URL` -> your domain path to `get_booking_status.php`
   - `UPLOAD_PROOF_URL` -> your domain path to `upload_proof.php`
    - For creating bookings, call `create_booking.php`.
    - For admin updates, use `admin_update_booking_status.php?id=<ID>&status=<pending|accepted|rejected>`.

## Testing

- Use `curl` to test endpoints:

```
curl -X POST https://example.com/get_booking_status.php \
  -d service=Events -d type=Wedding -d date=2025-10-01 -d time=10:00

curl -X POST https://example.com/upload_proof.php \
  -d service=Events -d type=Wedding -d date=2025-10-01 -d time=10:00 \
  -d image_base64="$(base64 -w0 sample.jpg)"
```

Verify that `payment_proofs` gets a new record and the file is saved under `uploads/proofs/`. Booking status should be `pending_payment` after upload.

## Status Flow

- New booking: `pending`
- Admin accepts (legacy `accepted`): `confirmed`
- Admin rejects (legacy `rejected`): `cancelled`
- User uploads payment screenshot: `pending_payment`
- Admin confirms payment: `paid`

## Security Notes

- Validate input types and lengths.
- Consider generating a booking reference code and use that for lookups.
- Add authentication and CSRF protections if exposing admin operations.
- Restrict upload file types to images with server-side validation.