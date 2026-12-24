-- Google Sheets synchronization tracking columns for bookings

ALTER TABLE bookings
  ADD COLUMN IF NOT EXISTS gsheets_sync_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS gsheets_synced_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS gsheets_row_range VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS gsheets_last_error TEXT NULL,
  ADD COLUMN IF NOT EXISTS gsheets_retry_count INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS gsheets_last_attempt_at DATETIME NULL;
