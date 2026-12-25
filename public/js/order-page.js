// One-page order. Every amount comes from the server; this file only sends choices and shows the answer.
(function () {
  const form = document.getElementById('orderForm');
  if (!form) return;
  const byId = id => document.getElementById(id);
  const text = form.dataset;
  const products = byId('orderProducts');
  const address = byId('checkoutAddressBox');
  const province = byId('recipientProvince');
  const status = byId('summaryStatus');
  const token = form.querySelector('[name=_token]').value;
  const pending = new Map();
  let version = 0, timer, running = Promise.resolve(), slip = form.querySelector('[name=slip]');

  const method = () => form.querySelector('.payment-radio:checked')?.value || '';

  function showMethod() {
    const chosen = method();
    const show = (id, on) => { const box = byId(id); if (box) box.style.display = on ? 'block' : 'none'; };
    show('qrBox', chosen === 'qr');
    show('bankBox', chosen === 'bank_transfer');
    show('codBox', chosen === 'cod');
    show('slipBox', chosen === 'qr' || chosen === 'bank_transfer');
  }

  // From the first change until the new answer is on screen: no old QR to pay, no order to send.
  function lock() {
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('.js-place-order-btn').forEach(button => { button.disabled = true; });
    const qr = byId('promptPayQr'), wait = byId('promptPayWait');
    if (qr) { qr.hidden = true; qr.removeAttribute('src'); wait.hidden = false; wait.textContent = text.textBusy; }
    form.querySelectorAll('[data-summary-total]').forEach(total => { total.textContent = '…'; });
    status.textContent = text.textBusy;
  }

  function render(answer) {
    byId('orderSummary').innerHTML = answer.summary_html;
    byId('orderPayment').innerHTML = answer.payment_html;
    // A chosen file cannot be put back by script, so the same input stays in use.
    const fresh = form.querySelector('[name=slip]');
    if (fresh && slip) fresh.replaceWith(slip); else slip = fresh || slip;
    answer.items.forEach(item => {
      const input = products.querySelector(`[data-product="${item.product_id}"] [data-quantity]`);
      if (input) { input.max = Math.max(item.available, item.quantity); if (!pending.has(String(item.product_id))) input.value = item.quantity; }
    });
    const inCart = new Set(answer.items.map(item => String(item.product_id)));
    products.querySelectorAll('[data-product]').forEach(row => {
      if (!inCart.has(row.dataset.product) && !pending.has(row.dataset.product)) row.querySelector('[data-quantity]').value = 0;
    });
    const badge = byId('cartBadge');
    if (badge) { badge.textContent = answer.quantity; badge.style.display = answer.quantity ? 'inline-block' : 'none'; }
    form.removeAttribute('aria-busy');
    showMethod();
  }

  async function sync(mine) {
    if (mine !== version) return;
    const items = Object.fromEntries(pending);
    const choice = { province: province.value, payment_method: method() };
    const change = pending.size > 0;
    const url = change ? text.itemsUrl : text.summaryUrl + '?' + new URLSearchParams(choice);
    try {
      const response = await fetch(url, {
        method: change ? 'PATCH' : 'GET',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: change ? JSON.stringify({ items, ...choice }) : undefined,
      });
      if (response.status === 419) { location.reload(); return; }
      if (!response.ok) throw new Error();
      const answer = await response.json();
      Object.keys(items).forEach(id => { if (pending.get(id) === items[id]) pending.delete(id); });
      if (mine !== version) return;
      render(answer);
      status.textContent = answer.notice || text.textDone;
    } catch (error) {
      if (mine !== version) return;
      status.textContent = text.textFailed + ' ';
      const retry = document.createElement('button');
      retry.type = 'button'; retry.className = 'btn btn-outline-brand'; retry.textContent = text.textRetry;
      retry.onclick = () => refresh(0);
      status.append(retry);
    }
  }

  function refresh(delay = 250) {
    const mine = ++version;
    lock();
    clearTimeout(timer);
    // One request at a time, so an older quantity can never land after a newer one.
    timer = setTimeout(() => { running = running.then(() => sync(mine)); }, delay);
  }

  function setQuantity(id, input, value) {
    const quantity = Math.min(Number(input.max) || 0, Math.max(0, Math.trunc(Number(value)) || 0));
    input.value = quantity;
    pending.set(id, quantity);
    refresh();
  }

  products.addEventListener('click', event => {
    const button = event.target.closest('[data-step]');
    if (!button) return;
    const row = button.closest('[data-product]'), input = row.querySelector('[data-quantity]');
    setQuantity(row.dataset.product, input, Number(input.value) + Number(button.dataset.step));
  });
  products.addEventListener('change', event => {
    if (event.target.matches('[data-quantity]')) setQuantity(event.target.closest('[data-product]').dataset.product, event.target, event.target.value);
  });
  products.addEventListener('keydown', event => {
    // Enter in a quantity box means "use this number", never "place the order".
    if (event.key === 'Enter' && event.target.matches('[data-quantity]')) { event.preventDefault(); event.target.dispatchEvent(new Event('change', { bubbles: true })); }
  });
  form.addEventListener('click', event => {
    const remove = event.target.closest('[data-remove]');
    if (remove) { pending.set(remove.dataset.remove, 0); refresh(0); }
  });
  form.addEventListener('change', event => { if (event.target.matches('.payment-radio')) showMethod(); });
  province.addEventListener('change', () => refresh());
  // Fires once the province list is loaded, so the total uses the province really selected.
  address.addEventListener('thai-address:ready', () => refresh());

  const saved = byId('savedAddressSelect');
  async function useSavedAddress() {
    const option = saved.selectedOptions[0];
    if (!option?.value) return;
    byId('recipientName').value = option.dataset.recipient || '';
    byId('recipientPhone').value = option.dataset.phone || '';
    byId('recipientAddress').value = option.dataset.address || '';
    ['province', 'district', 'subdistrict', 'postal'].forEach(part => { address.querySelector(`[data-${part}]`).dataset.value = option.dataset[part] || ''; });
    await window.initThaiAddressCascader(address);
  }
  saved?.addEventListener('change', useSavedAddress);

  const wantsTaxInvoice = byId('needsTaxInvoice');
  const showTaxInvoice = () => { byId('taxInvoiceBox').style.display = wantsTaxInvoice.checked ? 'flex' : 'none'; };
  if (wantsTaxInvoice) { wantsTaxInvoice.addEventListener('change', showTaxInvoice); showTaxInvoice(); }
  showMethod();
})();
