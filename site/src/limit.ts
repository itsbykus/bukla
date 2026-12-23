/** Reservations per visitor per UTC day (spec: "ziyaretçi başına günde en fazla 3"). */
export const DAILY_LIMIT = 3;

export const today = (now: Date): string => now.toISOString().slice(0, 10);

/** The visitor's ip is never stored: only SHA-256(salt|day|ip), dropped the next day. */
async function ipHash(ip: string, salt: string, day: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(`${salt}|${day}|${ip}`));
  return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, "0")).join("");
}

export async function underDailyLimit(db: D1Database, ip: string, salt: string, now: Date): Promise<boolean> {
  const day = today(now);
  const used = await db
    .prepare("SELECT count(*) AS n FROM rate_hits WHERE day = ? AND ip_hash = ?")
    .bind(day, await ipHash(ip, salt, day))
    .first<number>("n");

  return (used ?? 0) < DAILY_LIMIT;
}

export async function recordHit(db: D1Database, ip: string, salt: string, now: Date): Promise<void> {
  const day = today(now);
  await db.prepare("INSERT INTO rate_hits (day, ip_hash) VALUES (?, ?)").bind(day, await ipHash(ip, salt, day)).run();
}

export async function dropOldHits(db: D1Database, now: Date): Promise<void> {
  await db.prepare("DELETE FROM rate_hits WHERE day < ?").bind(today(now)).run();
}
