import { describe, expect, it } from "vitest";
import { visitorKey } from "../src/limit";

describe("visitorKey", () => {
  it("keeps an IPv4 address and takes the IPv4 out of an IPv4-mapped IPv6 address", () => {
    expect(visitorKey("203.0.113.5")).toBe("203.0.113.5");
    expect(visitorKey("::ffff:203.0.113.5")).toBe("203.0.113.5");
  });

  it("groups IPv6 by /64", () => {
    expect(visitorKey("2001:db8:1:2::1")).toBe(visitorKey("2001:0db8:0001:0002:ffff::9"));
    expect(visitorKey("2001:db8:1:2::1")).not.toBe(visitorKey("2001:db8:1:3::1"));
  });
});
