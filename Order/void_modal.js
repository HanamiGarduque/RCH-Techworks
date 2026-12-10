// Order/void_modal.js - shared "Void order/items" popup (admin). Needs SweetAlert2 on the page.
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const peso = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  async function post(body) {
    const r = await fetch('void_order.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
    const t = await r.text();
    try { return JSON.parse(t); } catch (e) { return {success: false, message: 'Server error (not JSON).'}; }
  }
  // source: 'pos' (order_id) | 'online' (refill_id)
  window.openVoid = async function (source, orderId, onDone) {
    const d = await post({action: 'load', source, order_id: orderId});
    if (!d.success) return Swal.fire({icon: 'error', title: 'Error', text: d.message});
    if (!d.can_void) return Swal.fire({icon: 'info', title: 'Cannot void', text: d.message});
    const rows = d.items.map(i => `
      <tr class="border-t"><td class="py-2 pr-2 text-left">${esc(i.name)}<div class="text-xs text-gray-400">${peso(i.unit_price)} × ${i.quantity}${i.is_service ? ' · service (no stock)' : ''}</div></td>
      <td class="py-2 text-center">${i.available}</td>
      <td class="py-2 text-right"><input type="number" min="0" max="${i.available}" value="0" data-id="${i.item_id}" data-max="${i.available}" ${i.available ? '' : 'disabled'} class="void-qty w-16 border rounded px-2 py-1 text-center"></td></tr>`).join('');
    const r = await Swal.fire({
      title: 'Void ' + esc(d.order.order_number),
      html: `<p style="font-size:14px;color:#6b7280;margin-bottom:8px">Choose the items (and quantity) to void. Stock is added back to inventory.</p>
        <table style="width:100%;font-size:14px"><thead><tr style="color:#6b7280"><th style="text-align:left">Item</th><th>Available</th><th style="text-align:right">Void qty</th></tr></thead><tbody>${rows}</tbody></table>
        <button type="button" id="voidAll" style="color:#2563eb;font-size:14px;margin-top:8px;text-decoration:underline">Void all items</button>
        <input id="voidPw" type="password" class="swal2-input" placeholder="Admin password to confirm" autocomplete="current-password">`,
      showCancelButton: true, confirmButtonText: 'Void', confirmButtonColor: '#dc2626', showLoaderOnConfirm: true,
      didOpen: () => document.getElementById('voidAll').onclick = () => document.querySelectorAll('.void-qty').forEach(i => i.value = i.dataset.max),
      preConfirm: async () => {
        const items = [...document.querySelectorAll('.void-qty')].map(i => ({item_id: +i.dataset.id, qty: Math.min(+i.value || 0, +i.dataset.max)})).filter(i => i.qty > 0);
        if (!items.length) { Swal.showValidationMessage('Select at least one item to void.'); return false; }
        const pw = document.getElementById('voidPw').value;
        if (!pw) { Swal.showValidationMessage('Enter your admin password.'); return false; }
        const res = await post({action: 'void', source, order_id: orderId, items, admin_password: pw});
        if (!res.success) { Swal.showValidationMessage(res.message); return false; }
        return res;
      }
    });
    if (r.isConfirmed) Swal.fire({icon: 'success', title: 'Voided', text: r.value.message}).then(() => onDone ? onDone() : location.reload());
  };
})();
