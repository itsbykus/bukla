/* @ds-bundle: {"format":4,"namespace":"Bukla","components":[{"name":"Logo"},{"name":"Button"},{"name":"Badge"},{"name":"ViewToggle"},{"name":"LinkButton"},{"name":"OfferCard"},{"name":"TimeSlots"}]} */
(function () {
  var React = window.React;
  var h = React.createElement;
  function cx() {
    var out = [];
    for (var i = 0; i < arguments.length; i++) if (arguments[i]) out.push(arguments[i]);
    return out.join(" ");
  }
  function assign(a, b) { var o = {}; var k; for (k in a) o[k] = a[k]; for (k in b) o[k] = b[k]; return o; }
  function omit(p, keys) { var o = {}; for (var k in p) if (keys.indexOf(k) < 0) o[k] = p[k]; return o; }

  function Mark(props) {
    var size = props.size || 32;
    return h("svg", { className: "bk-mark", width: size, height: size, viewBox: "0 0 64 64", fill: "none", "aria-hidden": "true" },
      h("path", { d: "M20 54V17c0-7-7-10-11-6-3 3-1 8 3 7", stroke: "currentColor", strokeWidth: 7, strokeLinecap: "round", strokeLinejoin: "round" }),
      h("circle", { cx: 35, cy: 41, r: 13, stroke: "currentColor", strokeWidth: 7 }));
  }

  function Logo(props) {
    var size = props.size || 32;
    var tone = props.tone || "brand";
    return h("span", { className: cx("bk-logo", "bk-logo-" + tone), role: "img", "aria-label": "Bukla", style: { fontSize: Math.round(size * 0.9) + "px", gap: Math.round(size * 0.12) + "px" } },
      h(Mark, { size: size }),
      props.markOnly ? null : h("span", { className: "bk-logo-word", "aria-hidden": "true" }, "bukla"));
  }

  function Button(props) {
    var variant = props.variant || "primary";
    var size = props.size || "md";
    var rest = omit(props, ["variant", "size", "block", "className", "children"]);
    return h("button", assign(rest, { type: props.type || "button", className: cx("bk-btn", "bk-btn-" + variant, "bk-btn-" + size, props.block && "bk-btn-block", props.className) }), props.children);
  }

  function Badge(props) {
    return h("span", { className: cx("bk-badge", "bk-badge-" + (props.tone || "neutral")) }, props.children);
  }

  function ViewToggle(props) {
    var value = props.value || "bio";
    var count = props.shopCount || 0;
    function item(id, label) {
      var on = value === id;
      return h("button", { type: "button", role: "tab", "aria-selected": on, className: cx("bk-toggle-item", on && "is-on"), onClick: function () { if (props.onChange) props.onChange(id); } }, label);
    }
    return h("div", { className: "bk-toggle", role: "tablist", "aria-label": "Sayfa görünümü" },
      item("bio", "Bio"),
      count > 0 ? item("shop", "Mağaza · " + count) : null);
  }

  function LinkButton(props) {
    return h("a", { className: "bk-link", href: props.href || "#" },
      h("span", { className: "bk-link-text" },
        h("span", { className: "bk-link-label" }, props.label),
        props.sublabel ? h("span", { className: "bk-link-sub" }, props.sublabel) : null),
      h("svg", { width: 20, height: 20, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 1.75, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": "true" }, h("path", { d: "M9 6l6 6-6 6" })));
  }

  var CTA = { appointment: "Randevu al", package: "Satın al", digital: "Satın al", membership: "Abone ol" };
  var KIND = { appointment: "Randevu", package: "Paket", digital: "Dijital", membership: "Üyelik" };
  function OfferCard(props) {
    var type = props.type || "appointment";
    return h("article", { className: "bk-offer" },
      h("div", { className: "bk-offer-media" },
        props.image ? h("img", { src: props.image, alt: "" }) : h("span", { className: "bk-offer-kind" }, KIND[type]),
        props.badge ? h("span", { className: "bk-offer-badge" }, h(Badge, { tone: props.badgeTone || "safran" }, props.badge)) : null),
      h("div", { className: "bk-offer-body" },
        h("h3", { className: "bk-offer-title" }, props.title),
        props.meta ? h("p", { className: "bk-offer-meta" }, props.meta) : null,
        h("p", { className: "bk-offer-price" },
          h("span", null, props.price),
          props.oldPrice ? h("s", { className: "bk-offer-old" }, props.oldPrice) : null),
        h(Button, { size: "sm", block: true, onClick: props.onAction }, props.cta || CTA[type])));
  }

  function TimeSlots(props) {
    var slots = props.slots || [];
    return h("div", { className: "bk-slots", role: "radiogroup", "aria-label": props.label || "Saat seç" },
      slots.map(function (s) {
        var on = props.value === s.time;
        return h("button", {
          key: s.time, type: "button", role: "radio", "aria-checked": on, disabled: !!s.full,
          "aria-label": s.full ? s.time + ", dolu" : s.time,
          className: cx("bk-slot", on && "is-on", s.full && "is-full"),
          onClick: function () { if (!s.full && props.onChange) props.onChange(s.time); }
        }, s.time);
      }));
  }

  window.Bukla = window.Bukla || {};
  var api = { Logo: Logo, Button: Button, Badge: Badge, ViewToggle: ViewToggle, LinkButton: LinkButton, OfferCard: OfferCard, TimeSlots: TimeSlots };
  for (var k in api) window.Bukla[k] = api[k];
})();
