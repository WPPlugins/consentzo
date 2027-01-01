/*
 * Where a visitor came from, for the enquiry they may send later: their first visit, and their last from somewhere else.
 * Kept (90 days, in the czsrc cookie) only while they agree to analytics or marketing cookies, and deleted once they don't.
 */
(function () {
  "use strict";
  var KEYS = ["utm_source", "utm_medium", "utm_campaign", "gclid", "gbraid", "wbraid", "fbclid", "msclkid"];

  function read(name) {
    var m = document.cookie.match(new RegExp("(?:^|; )" + name + "=([^;]*)"));
    try { return m && JSON.parse(decodeURIComponent(m[1])); } catch (e) { return null; }
  }
  function agreed() {
    var c = read("czc");
    if (c && c.d) return c.d.analytics === true || c.d.marketing === true;
    // Another banner, through the WP Consent API. With nobody asking, nothing is kept.
    if (typeof window.wp_has_consent === "function" && window.wp_consent_type) return window.wp_has_consent("statistics") || window.wp_has_consent("marketing");
    return false;
  }
  function write(v, days) {
    document.cookie = "czsrc=" + encodeURIComponent(JSON.stringify(v)) + "; Max-Age=" + days * 86400 + "; Path=/; SameSite=Lax" + (location.protocol === "https:" ? "; Secure" : "");
  }
  // This page's own visit, read once: the answer is the same whenever they agree.
  var now = { t: Math.floor(Date.now() / 1000), p: location.pathname.slice(0, 100) };
  var q = new URLSearchParams(location.search), outside = false, inside = false;
  KEYS.forEach(function (k) { var v = q.get(k); if (v) { now[k] = v.slice(0, 250); outside = true; } });
  try {
    var from = document.referrer && new URL(document.referrer).hostname.replace(/^www\./, "");
    if (from === location.hostname.replace(/^www\./, "")) inside = true;
    else if (from) { now.r = from.slice(0, 100); outside = true; }
  } catch (e) {}

  function keep() {
    var had = read("czsrc");
    if (!agreed()) { if (had) write({}, 0); return; }
    // Agreed to only on a later page: how they arrived is gone, and isn't made up.
    if (!outside && (had || inside)) return;
    write({ f: (had && had.f) || now, l: outside || !had ? now : had.l }, 90);
  }
  keep();
  window.addEventListener("consentzo:change", keep);
  document.addEventListener("wp_listen_for_consent_change", function () { setTimeout(keep, 0); });
})();
