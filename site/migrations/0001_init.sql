-- getbukla.com bekleme listesi. Yalnızca e-posta, ad ve onay; IP saklanmaz (rate_counts yalnızca günlük tuzlu özet, ertesi gün silinir).
CREATE TABLE reservations (
  id INTEGER PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  email TEXT NOT NULL,
  consent_version TEXT NOT NULL,
  consented_at TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE INDEX reservations_email ON reservations (email);

-- One row per visitor per day; n is claimed atomically (src/limit.ts).
CREATE TABLE rate_counts (
  day TEXT NOT NULL,
  ip_hash TEXT NOT NULL,
  n INTEGER NOT NULL,
  PRIMARY KEY (day, ip_hash)
);
