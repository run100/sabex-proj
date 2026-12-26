(function () {
  var MAX_TOASTS = 4;
  var DEFAULT_DURATION = 3200;
  var stack = null;

  function ensureStack() {
    if (stack && stack.isConnected) return stack;
    var root = document.getElementById('trades-ui') || document.body;
    stack = document.createElement('ol');
    stack.className = 'trades-toast-stack';
    stack.setAttribute('role', 'status');
    stack.setAttribute('aria-live', 'polite');
    stack.setAttribute('aria-atomic', 'false');
    root.appendChild(stack);
    return stack;
  }

  function dismiss(item) {
    if (!item || item.dataset.removing === '1') return;
    item.dataset.removing = '1';
    item.classList.add('is-leaving');
    window.setTimeout(function () {
      if (item.parentNode) item.parentNode.removeChild(item);
    }, 220);
  }

  function show(message, tone, options) {
    var text = String(message || '').trim();
    if (!text) return;
    var list = ensureStack();
    while (list.children.length >= MAX_TOASTS) {
      list.removeChild(list.lastElementChild);
    }

    var item = document.createElement('li');
    item.className = 'trades-toast-item trades-toast-item--' + (tone || 'info');
    item.textContent = text;
    item.addEventListener('click', function () {
      dismiss(item);
    });
    list.insertBefore(item, list.firstChild);

    var duration = options && typeof options.duration === 'number'
      ? Math.max(800, options.duration)
      : DEFAULT_DURATION;
    window.setTimeout(function () {
      dismiss(item);
    }, duration);
  }

  window.toast = {
    success: function (message, options) { show(message, 'success', options); },
    error: function (message, options) { show(message, 'error', options); },
    info: function (message, options) { show(message, 'info', options); },
  };

  window.tradesToast = function (message, options) {
    window.toast.success(message, options);
  };
})();
