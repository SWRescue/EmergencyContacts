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
      '    <button type="button" class="btn" data-confirm-cancel></button>' +
      '    <button type="button" class="btn btn-danger" data-confirm-ok></button>' +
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
    if (typeof HTMLDialogElement !== 'function') {
      return Promise.resolve(window.confirm(form.getAttribute('data-confirm')));
    }
    dialog = dialog || buildDialog();
    var ok = dialog.querySelector('[data-confirm-ok]');
    var btn = submitter || form.querySelector('[type=submit]');
    ok.textContent = form.getAttribute('data-confirm-ok') || (btn && btn.textContent.trim()) || 'OK';
    var danger = !!form.querySelector('.btn-danger, .btn-danger-outline');
    ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    dialog.classList.toggle('is-danger', danger);
    dialog.querySelector('#confirm-text').textContent = form.getAttribute('data-confirm');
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
