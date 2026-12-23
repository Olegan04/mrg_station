</main>
<footer>Данные: mgr.imces.ru · Время UTC</footer>
<div class="modal-backdrop" id="modal" hidden>
  <div class="modal" role="dialog" aria-modal="true">
    <p id="modalText"></p>
    <button class="btn" type="button" id="modalOk">Понятно</button>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('modal');
  var text = document.getElementById('modalText');
  function show(msg) { text.textContent = msg; modal.hidden = false; }
  function hide() { modal.hidden = true; }
  document.getElementById('modalOk').addEventListener('click', hide);
  modal.addEventListener('click', function (e) { if (e.target === modal) hide(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
  // выгрузка только после лёгкой проверки готовности: иначе всплывающее
  // окно на этой же странице, без перехода на страницу с текстом ошибки
  function check(url, proceed) {
    fetch(url).then(function (r) { return r.json(); }).then(function (j) {
      if (j.state === 'ready') { proceed(); }
      else { show(j.message || 'Данных ещё нет — дождитесь загрузки и повторите попытку позже.'); }
    }).catch(function () { proceed(); });
  }
  document.querySelectorAll('form.export').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var q = new URLSearchParams(new FormData(form));
      q.set('check', '1');
      check(form.action + '?' + q.toString(), function () { form.submit(); });
    });
  });
  document.querySelectorAll('a.js-export').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      check(a.href + '?check=1', function () { window.location.href = a.href; });
    });
  });
})();
</script>
</body>
</html>
