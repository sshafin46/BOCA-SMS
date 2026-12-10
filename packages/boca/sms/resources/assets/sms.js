/* BOCA SMS module. Waits for the page (and the PMP's jQuery) to load, then wires up the extras.
   Everything works without JavaScript too; this only makes it nicer. */
(function () {
  var GSM = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
  var EXT = "^{}\\[~]|€\f";

  // Same rules as Boca\Sms\Support\Segments in PHP.
  function segments(text) {
    var len = 0;
    for (var ch of text) {
      if (GSM.indexOf(ch) >= 0) len += 1;
      else if (EXT.indexOf(ch) >= 0) len += 2;
      else {
        var u = text.length;
        return { len: u, n: u <= 70 ? 1 : Math.ceil(u / 67), max: u <= 70 ? 70 : 67, bad: ch };
      }
    }
    return { len: len, n: len === 0 ? 0 : len <= 160 ? 1 : Math.ceil(len / 153), max: len <= 160 ? 160 : 153, bad: "" };
  }

  // The code that will replace {pickup_code}: what staff typed, or the automatic one.
  function pickupCode(form) {
    var box = form && form.querySelector("input[name=pickup_code]");
    if (!box) return "XX0000";
    var typed = box.value.replace(/[\s-]+/g, "").toUpperCase();
    return typed || box.getAttribute("data-pickup-auto") || "XX0000";
  }

  function updateCount(ta) {
    var out = document.getElementById(ta.getAttribute("data-count"));
    var code = pickupCode(ta.form);
    var filled = ta.value.split("{pickup_code}").join(code);
    if (!out) {} else if (!ta.value) { out.textContent = ""; } else {
      var s = segments(filled);
      out.textContent = s.len + "/" + s.max + " · " + s.n + " text" + (s.n === 1 ? "" : "s") + (s.bad ? " · Unicode because of “" + s.bad + "”" : "");
    }
    var hint = ta.form && ta.form.querySelector("[data-pickup-hint]");
    if (hint) {
      hint.hidden = ta.value.indexOf("{pickup_code}") < 0;
      var box = hint.querySelector("input[name=pickup_code]");
      var manual = !!(box && box.value.trim());
      hint.querySelectorAll("[data-pickup-mode]").forEach(function (el) { el.hidden = (el.getAttribute("data-pickup-mode") === "manual") !== manual; });
    }
    var prev = document.getElementById(ta.getAttribute("data-preview") || "");
    if (prev) prev.textContent = filled;
  }

  function init() {
    document.querySelectorAll("textarea[data-count]").forEach(function (ta) {
      updateCount(ta);
      ta.addEventListener("input", function () { updateCount(ta); });
    });

    // Pickup code box: upper-case as you type, refresh counter and preview, "Automatic" clears it.
    document.querySelectorAll("input.pickup-input").forEach(function (box) {
      var ta = box.form && box.form.querySelector("textarea[data-count]");
      box.addEventListener("input", function () {
        var pos = box.selectionStart;
        box.value = box.value.toUpperCase();
        box.setSelectionRange(pos, pos);
        box.classList.toggle("is-invalid", box.value.trim() !== "" && !/^[A-Z0-9]{2,12}$/.test(box.value.replace(/[\s-]+/g, "")));
        if (ta) updateCount(ta);
      });
    });
    document.querySelectorAll("[data-pickup-reset]").forEach(function (b) {
      b.addEventListener("click", function () {
        var box = b.parentNode.querySelector("input[name=pickup_code]");
        box.value = ""; box.classList.remove("is-invalid");
        var ta = b.form && b.form.querySelector("textarea[data-count]");
        if (ta) updateCount(ta);
      });
    });

    // A checkbox with data-enables="buttonId" unlocks that button.
    document.querySelectorAll("[data-enables]").forEach(function (cb) {
      var btn = document.getElementById(cb.getAttribute("data-enables"));
      if (!btn) return;
      btn.disabled = !cb.checked;
      cb.addEventListener("change", function () { btn.disabled = !cb.checked; });
    });

    // Selects with data-autosubmit submit their form when changed (Select2 ones are handled below).
    var hasSelect2 = !!(window.jQuery && window.jQuery.fn.select2);
    document.querySelectorAll("[data-autosubmit]").forEach(function (el) {
      if (hasSelect2 && el.classList.contains("js-select2")) return;
      el.addEventListener("change", function () { el.form.submit(); });
    });

    var msgs = document.getElementById("sms-msgs");
    if (msgs) msgs.scrollTop = msgs.scrollHeight;

    var draft = document.getElementById("sms-draft");
    if (draft) {
      draft.addEventListener("keydown", function (e) {
        if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) { e.preventDefault(); draft.form.requestSubmit(draft.form.querySelector("[value=reply]")); }
      });
    }

    // Template editor: insert {variable} into the box you were typing in.
    var lastBox = null;
    document.querySelectorAll("textarea[data-count]").forEach(function (ta) { ta.addEventListener("focus", function () { lastBox = ta; }); });
    document.querySelectorAll("[data-insert]").forEach(function (b) {
      b.addEventListener("click", function () {
        var ta = lastBox || document.querySelector("textarea[data-count]");
        if (!ta || ta.disabled || ta.readOnly) return;
        ta.focus();
        ta.setRangeText("{" + b.getAttribute("data-insert") + "}", ta.selectionStart, ta.selectionEnd, "end");
        updateCount(ta);
      });
    });

    document.querySelectorAll("[data-toggle-panel]").forEach(function (b) {
      b.addEventListener("click", function () { document.querySelector(".sms-inbox").classList.toggle("showp"); });
    });

    // Select2 and DataTables, when the PMP (or the CDN) provides them.
    var $ = window.jQuery;
    if ($ && $.fn.select2) {
      $(".js-select2").each(function () {
        var el = $(this);
        el.select2({ width: el.data("width") || "100%", minimumResultsForSearch: el.data("search") === false ? Infinity : 6 })
          .on("select2:select", function () { if (el.is("[data-autosubmit]")) el.closest("form")[0].submit(); });
      });
    }
    if ($ && $.fn.DataTable) {
      $(".js-datatable").each(function () {
        $(this).DataTable({ paging: false, info: false, order: [], language: { search: "", searchPlaceholder: "Filter this table" } });
      });
    }

    // Inbox: look for new messages every 20 seconds while nobody is typing.
    if (document.querySelector("[data-refresh]")) {
      setInterval(function () {
        var a = document.activeElement;
        var busy = a && ["INPUT", "SELECT", "TEXTAREA"].indexOf(a.tagName) >= 0;
        var code = document.getElementById("sms-pickup");
        var typing = (draft && draft.value.trim() !== "") || (code && code.value.trim() !== "");
        if (!busy && !typing && !document.querySelector(".select2-container--open")) location.reload();
      }, 20000);
    }
  }

  if (document.readyState === "complete") init();
  else window.addEventListener("load", init);
})();
