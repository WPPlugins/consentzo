/* Consentzo's WhatsApp button: the card opens first, and WhatsApp once it is sent. */
(function () {
  "use strict";
  document.querySelectorAll(".cz-wa").forEach(function (box) {
    var card = box.querySelector("form"), link = box.querySelector(".cz-wa-open"), since = 0;

    function show(on) {
      card.hidden = !on;
      link.setAttribute("aria-expanded", on ? "true" : "false");
      if (on) { since = Date.now(); card.elements.name.focus(); }
    }
    link.setAttribute("role", "button");
    show(false);
    link.addEventListener("click", function (e) { e.preventDefault(); show(card.hidden); });
    box.addEventListener("keydown", function (e) { if (e.key === "Escape" && !card.hidden) { show(false); link.focus(); } });

    card.addEventListener("submit", function (e) {
      e.preventDefault();
      var said = card.elements.message.value.trim();
      var data = new URLSearchParams(new FormData(card));
      data.set("action", "consentzo_whatsapp");
      data.set("after", String(Date.now() - since));
      // WhatsApp opens now, in the click itself, or the browser would block it; the enquiry goes on by itself.
      var to = new URL(link.href);
      if (said) to.searchParams.set("text", said);
      window.open(to.href, "_blank", "noopener");
      fetch(box.getAttribute("data-ajax"), { method: "POST", body: data, credentials: "same-origin", keepalive: true }).catch(function () {});
      card.reset();
      show(false);
    });
  });
})();
