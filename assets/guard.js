/*
 * Consentzo's guard: what the page and its scripts load from a known tracker waits until the visitor agrees to its
 * purpose, and is started then. Runs before every other script on the page. The choice is Consentzo's own (the czc cookie).
 */
(function () {
  "use strict";
  var cfg = __CONSENTZO__;
  var waiting = [], once = [];

  function choice() {
    var m = document.cookie.match(/(?:^|; )czc=([^;]*)/);
    try { return (m && JSON.parse(decodeURIComponent(m[1])).d) || {}; } catch (e) { return {}; }
  }
  function allowed(purpose) { return purpose === "necessary" || choice()[purpose] === true; }
  function ruleOf(url) {
    var u;
    try { u = new URL(url, location.href); } catch (e) { return null; }
    var host = u.hostname.toLowerCase().replace(/^www\./, "");
    for (var i = 0; i < cfg.rules.length; i++) {
      var rule = cfg.rules[i][0], cut = rule.indexOf("/"), want = cut < 0 ? rule : rule.slice(0, cut), path = cut < 0 ? "" : rule.slice(cut);
      if ((host === want || host.slice(-want.length - 1) === "." + want) && (!path || u.pathname.indexOf(path) === 0)) return cfg.rules[i];
    }
    return null;
  }

  // What another script adds: its address is kept, and given to it when agreed to.
  [["HTMLScriptElement", 1], ["HTMLIFrameElement", 1], ["HTMLImageElement", 0]].forEach(function (k) {
    var proto = window[k[0]] && window[k[0]].prototype;
    var was = proto && Object.getOwnPropertyDescriptor(proto, "src");
    if (!was || !was.set || !was.configurable) return;
    var setAttribute = proto.setAttribute;
    function set(el, value, go) {
      var rule = ruleOf(value), purpose = rule && rule[1];
      if (!purpose || allowed(purpose) || el.consentzoShown) return go();
      // Pixels are counted once: no more than a page's worth is kept.
      if (waiting.length < 200) waiting.push({ purpose: purpose, el: el, go: go });
      if (k[0] === "HTMLIFrameElement") placeholder(el, go, rule[2]);
    }
    Object.defineProperty(proto, "src", {
      configurable: true, enumerable: was.enumerable, get: was.get,
      set: function (v) { var el = this; set(el, v, function () { was.set.call(el, v); }); }
    });
    proto.setAttribute = function (name, v) {
      var el = this;
      if (String(name).toLowerCase() !== "src") return setAttribute.call(el, name, v);
      set(el, v, function () { setAttribute.call(el, name, v); });
    };
  });

  function placeholder(frame, go, name) {
    if (/^[01](px)?$/.test(frame.getAttribute("width") || "") || /^[01](px)?$/.test(frame.getAttribute("height") || "") || frame.style.display === "none") return;
    if (!frame.srcdoc) frame.srcdoc = cfg.embed.replace("{name}", function () { return name; });
    listen(frame, go);
  }
  // The two buttons in an embed's place: this one only, or Consentzo's choices.
  function listen(frame, go) {
    function ready() {
      var d;
      try { d = frame.contentDocument; } catch (e) {}
      if (!d) return;
      d.addEventListener("click", function (e) {
        var b = e.target.closest ? e.target.closest("button") : null;
        if (!b) return;
        if (b.hasAttribute("data-load")) { frame.consentzoShown = true; frame.removeAttribute("srcdoc"); go(); }
        else if (window.Consentzo) window.Consentzo.open();
      });
    }
    frame.addEventListener("load", ready);
    if (frame.contentDocument && frame.contentDocument.readyState === "complete") ready();
  }
  function show(el) {
    el.removeAttribute("data-consentzo-wait");
    el.removeAttribute("srcdoc");
    ["srcdoc", "srcset", "src"].forEach(function (a) {
      var v = el.getAttribute("data-consentzo-" + a);
      if (v !== null) { el.removeAttribute("data-consentzo-" + a); el.consentzoShown = true; el.setAttribute(a, v); }
    });
  }

  // Scripts written in the page: started in the page's order, each after the one before it has loaded.
  var line = [], busy = false;
  function next() {
    if (busy) return;
    var s = line.shift();
    if (!s) return;
    if (!s.parentNode) return next();
    var run = document.createElement("script");
    for (var i = 0; i < s.attributes.length; i++) {
      var a = s.attributes[i];
      if (a.name !== "type" && a.name !== "data-type" && a.name !== "data-consentzo-wait" && a.name !== "src") run.setAttribute(a.name, a.value);
    }
    if (s.nonce) run.nonce = s.nonce;
    if (s.getAttribute("data-type")) run.type = s.getAttribute("data-type");
    var src = s.getAttribute("src");
    if (!src) run.text = s.text;
    else {
      busy = !s.hasAttribute("async");
      run.async = s.hasAttribute("async");
      if (busy) run.onload = run.onerror = function () { busy = false; next(); };
      run.src = src;
    }
    s.parentNode.replaceChild(run, s);
    next();
  }

  function release() {
    var left = [];
    waiting.forEach(function (w) { if (allowed(w.purpose)) { w.el.removeAttribute("srcdoc"); w.go(); } else left.push(w); });
    waiting = left;
    document.querySelectorAll("[data-consentzo-wait]").forEach(function (el) {
      if (!allowed(el.getAttribute("data-consentzo-wait"))) return;
      if (el.tagName === "SCRIPT") { if (once.indexOf(el) < 0) { once.push(el); line.push(el); } } else show(el);
    });
    next();
  }

  // Cookies trackers left while they were allowed: gone once they aren't.
  function clean() {
    var names = document.cookie.split("; ").map(function (c) { return c.split("=")[0]; });
    var parts = location.hostname.split(".");
    Object.keys(cfg.cookies).forEach(function (purpose) {
      if (allowed(purpose)) return;
      var re = new RegExp(cfg.cookies[purpose]);
      names.forEach(function (n) {
        if (!re.test(n)) return;
        var gone = n + "=; Max-Age=0; Path=/";
        document.cookie = gone;
        for (var i = 0; i < parts.length - 1; i++) document.cookie = gone + "; Domain=." + parts.slice(i).join(".");
      });
    });
  }

  // Google's consent mode (v2): refused until agreed to, and told of each choice.
  function google(what) {
    var c = choice(), ads = c.marketing ? "granted" : "denied", stats = c.analytics ? "granted" : "denied", rest = c.functional ? "granted" : "denied";
    var says = { ad_storage: ads, ad_user_data: ads, ad_personalization: ads, analytics_storage: stats, functionality_storage: rest, personalization_storage: rest, security_storage: "granted" };
    if (what === "default" && cfg.google === "mode") says.wait_for_update = 500;
    window.dataLayer = window.dataLayer || [];
    (function () { window.dataLayer.push(arguments); })("consent", what, says);
    if (typeof window.clarity === "function") window.clarity("consentv2", { ad_Storage: ads, analytics_Storage: stats });
  }

  google("default");
  clean();
  // Embeds and scripts written in the page are there to be started once it has been read.
  function begin() {
    document.querySelectorAll("iframe[data-consentzo-wait]").forEach(function (f) { listen(f, function () { show(f); }); });
    release();
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", begin); else begin();
  window.addEventListener("consentzo:change", function () { google("update"); clean(); release(); });
})();
