(function () {
  'use strict';

  document.addEventListener('click', function (ev) {
    var copy = ev.target.closest('[data-copy]');
    if (copy) {
      var input = document.getElementById(copy.getAttribute('data-copy'));
      if (!input) return;
      input.select();
      var done = function () {
        var label = copy.textContent;
        copy.textContent = copy.getAttribute('data-copied') || label;
        setTimeout(function () { copy.textContent = label; }, 1500);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
      } else {
        document.execCommand('copy');
        done();
      }
      return;
    }
    if (ev.target.closest('[data-print]')) {
      window.print();
      return;
    }
    // Vorlage (z. B. Impressum, Datenschutz) in ein Textfeld einfügen
    var tplBtn = ev.target.closest('[data-template]');
    if (tplBtn) {
      var tpl = document.getElementById(tplBtn.getAttribute('data-template'));
      var area = document.getElementById(tplBtn.getAttribute('data-target'));
      if (!tpl || !area) return;
      var fill = function () {
        area.value = tpl.content ? tpl.content.textContent : tpl.textContent;
        area.scrollTop = 0;
        // Ersten Platzhalter markieren, damit man gleich lostippen kann
        var m = /\[[^\[\]\n]{2,100}\]/.exec(area.value);
        if (m) {
          area.setSelectionRange(m.index, m.index + m[0].length);
        }
        area.focus({ preventScroll: false });
      };
      if (area.value.trim() === '') {
        fill();
      } else {
        confirmDialog(tplBtn.getAttribute('data-replace') || 'Replace?', tplBtn.textContent.trim(), true)
          .then(function (yes) { if (yes) fill(); });
      }
    }
  });

  // Bestätigungsdialog im Stil der Seite (statt window.confirm)
  var dialog = null;
  function buildDialog() {
    var body = document.body;
    var d = document.createElement('dialog');
    d.className = 'confirm-dialog';
    d.setAttribute('aria-labelledby', 'confirm-title');
    d.setAttribute('aria-describedby', 'confirm-text');
    d.innerHTML =
      '<div class="confirm-icon" aria-hidden="true">!</div>' +
      '<div class="confirm-body">' +
      '  <h2 id="confirm-title"></h2>' +
      '  <p id="confirm-text"></p>' +
      '  <div class="confirm-actions">' +
      '    <button type="button" class="btn btn-danger" data-confirm-ok></button>' +
      '    <button type="button" class="btn" data-confirm-cancel></button>' +
      '  </div>' +
      '</div>';
    d.querySelector('[data-confirm-cancel]').textContent = body.getAttribute('data-confirm-cancel') || 'Cancel';
    d.querySelector('#confirm-title').textContent = body.getAttribute('data-confirm-title') || '';
    d.querySelector('[data-confirm-cancel]').addEventListener('click', function () { d.close('cancel'); });
    d.querySelector('[data-confirm-ok]').addEventListener('click', function () { d.close('ok'); });
    // Klick auf den abgedunkelten Hintergrund schliesst den Dialog
    d.addEventListener('click', function (e) { if (e.target === d) d.close('cancel'); });
    body.appendChild(d);
    return d;
  }

  function askConfirm(form, submitter) {
    var btn = submitter || form.querySelector('[type=submit]');
    return confirmDialog(
      form.getAttribute('data-confirm'),
      form.getAttribute('data-confirm-ok') || (btn && btn.textContent.trim()) || 'OK',
      !!form.querySelector('.btn-danger, .btn-danger-outline')
    );
  }

  function confirmDialog(message, okLabel, danger) {
    if (typeof HTMLDialogElement !== 'function') {
      return Promise.resolve(window.confirm(message));
    }
    dialog = dialog || buildDialog();
    var ok = dialog.querySelector('[data-confirm-ok]');
    ok.textContent = okLabel;
    ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    dialog.classList.toggle('is-danger', danger);
    dialog.querySelector('#confirm-text').textContent = message;
    dialog.returnValue = '';
    return new Promise(function (resolve) {
      dialog.addEventListener('close', function onClose() {
        dialog.removeEventListener('close', onClose);
        resolve(dialog.returnValue === 'ok');
      });
      dialog.showModal();
      dialog.querySelector('[data-confirm-cancel]').focus();
    });
  }

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.hasAttribute('data-confirm') || form.dataset.confirmed === '1') {
      return;
    }
    ev.preventDefault();
    var submitter = ev.submitter || null;
    askConfirm(form, submitter).then(function (yes) {
      if (!yes) return;
      form.dataset.confirmed = '1';
      if (form.requestSubmit) {
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
      } else {
        form.submit();
      }
    });
  });
})();
