// Address check while typing and the reservation form (API: site/src/api.ts).
(() => {
  const form = document.getElementById("ayir");
  if (!form) return;
  const name = form.elements.ad;
  const hint = document.getElementById("ad-durum");
  const error = document.getElementById("form-hata");
  const defaultHint = hint.textContent;
  const button = form.querySelector("button[type=submit]");
  // Disabled in the HTML: without this script the browser would send the form as a GET, email in the URL.
  button.disabled = false;
  const reasons = {
    bicim: "Yalnızca küçük harf, rakam ve tek tire kullan. Türkçe karakter ve boşluk olmaz.",
    uzunluk: "Adres 3 ile 40 karakter arasında olmalı.",
    yasakli: "Bu adres Bukla'ya ayrılmış, başka bir ad seç.",
  };
  const errors = {
    gecersiz_ad: "Bu adres kullanılamıyor, başka bir ad seç.",
    gecersiz_eposta: "E-posta adresini kontrol et.",
    onay_yok: "Devam etmek için aydınlatma metnini onayla.",
    robot: "Robot olmadığını doğrulayamadık. Sayfayı yenileyip yeniden dene.",
    sinir: "Bugün bu cihazdan yeterince adres ayrıldı. Yarın yeniden dene.",
    alinmis: "Bu adres az önce alındı, başka bir ad seç.",
    bozuk_istek: "Bir şeyler eksik kaldı. Sayfayı yenileyip yeniden dene.",
    hazir_degil: "Adres ayırma şu an çalışmıyor. Biraz sonra yeniden dene.",
  };
  const say = (text, kind) => {
    hint.textContent = text;
    hint.className = "hint" + (kind ? ` is-${kind}` : "");
  };

  let timer;
  let asked = "";
  name.addEventListener("input", () => {
    clearTimeout(timer);
    const value = name.value.trim().toLowerCase();
    if (!value) {
      asked = "";
      return say(defaultHint);
    }
    asked = value;
    timer = setTimeout(async () => {
      try {
        const res = await (await fetch(`/api/adres/${encodeURIComponent(value)}`)).json();
        if (asked !== value) return;
        if (res.hata === "sinir") say("Çok hızlı denedin. Biraz bekleyip yeniden yaz.", "bad");
        else if (res.durum === "uygun") say(`${value}.bukla.app boşta.`, "ok");
        else if (res.durum === "alinmis") say(`${value}.bukla.app alınmış, başka bir ad seç.`, "bad");
        else say(reasons[res.neden] ?? reasons.bicim, "bad");
      } catch {
        say(defaultHint);
      }
    }, 300);
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    error.textContent = "";
    button.disabled = true;
    try {
      const res = await fetch("/api/bekleme", {
        method: "POST",
        headers: { "content-type": "application/json" },
        body: JSON.stringify({
          ad: name.value,
          eposta: form.elements.eposta.value,
          onay: form.elements.onay.checked,
          turnstile: form.querySelector("[name=cf-turnstile-response]")?.value ?? "",
        }),
      });
      const body = await res.json();
      if (res.ok) {
        document.getElementById("ayrilan").textContent = body.adres;
        form.classList.add("is-done");
        form.querySelector(".done h2").focus();
        return;
      }
      error.textContent = errors[body.hata] ?? errors.bozuk_istek;
    } catch {
      error.textContent = "Bağlantı kurulamadı. Biraz sonra yeniden dene.";
    } finally {
      button.disabled = false;
      window.turnstile?.reset();
    }
  });
})();
