/** Reservations per visitor per UTC day (spec: "ziyaretçi başına günde en fazla 3"). */
export const DAILY_LIMIT = 3;

export const today = (now: Date): string => now.toISOString().slice(0, 10);

/** One visitor: an IPv4 address, or an IPv6 /64 (one home or phone gets a whole /64). */
export function visitorKey(ip: string): string {
  // IPv4, or IPv4 inside an IPv4-mapped IPv6 address (::ffff:a.b.c.d).
  if (ip.includes(".")) return ip.slice(ip.lastIndexOf(":") + 1);
  const [head, tail = ""] = ip.toLowerCase().split("::");
  const left = head ? head.split(":") : [];
  const right = ip.includes("::") && tail ? tail.split(":") : [];
  const groups = [...left, ...Array(Math.max(0, 8 - left.length - right.length)).fill("0"), ...right];

  return groups.slice(0, 4).map((g) => g.padStart(4, "0")).join(":") + "::/64";
}

/** The visitor's ip is never stored: only SHA-256(salt|day|visitor), dropped the next day. */
async function ipHash(ip: string, salt: string, day: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(`${salt}|${day}|${visitorKey(ip)}`));
  return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, "0")).join("");
}

/** Takes one of today's slots in a single statement, so concurrent requests cannot pass the limit together. */
export async function claimSlot(db: D1Database, ip: string, salt: string, now: Date): Promise<boolean> {
  const day = today(now);
  const row = await db
    .prepare(
      "INSERT INTO rate_counts (day, ip_hash, n) VALUES (?, ?, 1) ON CONFLICT (day, ip_hash) DO UPDATE SET n = n + 1 WHERE n < ? RETURNING n",
    )
    .bind(day, await ipHash(ip, salt, day), DAILY_LIMIT)
    .first();

  return row !== null;
}

/** Gives a slot back when the reservation itself failed (name taken). */
export async function releaseSlot(db: D1Database, ip: string, salt: string, now: Date): Promise<void> {
  const day = today(now);
  await db.prepare("UPDATE rate_counts SET n = n - 1 WHERE day = ? AND ip_hash = ? AND n > 0").bind(day, await ipHash(ip, salt, day)).run();
}

export async function dropOldCounts(db: D1Database, now: Date): Promise<void> {
  await db.prepare("DELETE FROM rate_counts WHERE day < ?").bind(today(now)).run();
}
