-- getbukla.com bekleme listesi. Yalnızca e-posta, ad ve onay; IP saklanmaz (rate_hits yalnızca günlük tuzlu özet, ertesi gün silinir).
CREATE TABLE reservations (
  id INTEGER PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  email TEXT NOT NULL,
  consent_version TEXT NOT NULL,
  consented_at TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE INDEX reservations_email ON reservations (email);

CREATE TABLE rate_hits (
  day TEXT NOT NULL,
  ip_hash TEXT NOT NULL
);
CREATE INDEX rate_hits_day_ip ON rate_hits (day, ip_hash);
