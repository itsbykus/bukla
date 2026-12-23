const SITEVERIFY = "https://challenges.cloudflare.com/turnstile/v0/siteverify";

/** True only when Turnstile itself says success; any error or odd answer counts as a robot. */
export async function verifyTurnstile(token: string, secret: string, ip: string | null): Promise<boolean> {
  const body = new FormData();
  body.set("secret", secret);
  body.set("response", token);
  if (ip) body.set("remoteip", ip);

  try {
    // A hung siteverify must not hold the visitor's request open: the timeout lands in the catch.
    const answer = await (await fetch(SITEVERIFY, { method: "POST", body, signal: AbortSignal.timeout(5000) })).json<{ success?: unknown }>();
    return answer.success === true;
  } catch {
    return false;
  }
}
