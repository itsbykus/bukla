const SITEVERIFY = "https://challenges.cloudflare.com/turnstile/v0/siteverify";

/** True only when Turnstile itself says success; any error or odd answer counts as a robot. */
export async function verifyTurnstile(token: string, secret: string, ip: string | null): Promise<boolean> {
  const body = new FormData();
  body.set("secret", secret);
  body.set("response", token);
  if (ip) body.set("remoteip", ip);

  try {
    const answer = await (await fetch(SITEVERIFY, { method: "POST", body })).json<{ success?: unknown }>();
    return answer.success === true;
  } catch {
    return false;
  }
}
