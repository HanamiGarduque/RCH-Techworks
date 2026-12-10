<?php
// Customer/request_return.php - Shopee-style "Request Return/Refund" (3 steps).
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('customer');
$orderNumber = trim($_GET['order_number'] ?? '');
if ($orderNumber === '') { header('Location: my_orders.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Request Return/Refund - RCH Water</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>body{font-family:'Poppins',sans-serif;padding-left:5rem;margin:0}</style>
</head>
<body class="bg-gray-100">
<script src="includes/sidebar.js"></script>
<div class="min-h-screen">
  <?php $pageTitle = "Request Return/Refund"; $pageSubtitle = "Tell us what went wrong with your order."; include 'includes/header.php'; ?>
  <div class="max-w-2xl mx-auto p-5">
    <a href="my_orders.php" class="text-blue-600 text-sm"><i class="fas fa-arrow-left mr-1"></i>Back to My Orders</a>
    <div id="app" class="mt-4"><p class="text-gray-500">Loading…</p></div>
  </div>
</div>

<script>
const ORDER = <?= json_encode($orderNumber) ?>;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const peso = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const app = document.getElementById('app');
const S = {cat: '', reason: '', items: [], reasons: {}, photos: [], resolution: 'refund'};
const CAT_ICON = {'Received Damaged Item(s)': ['fa-heart-crack', 'Physical or functional damage on the item'], 'Received Incorrect Item(s)': ['fa-ban', 'Wrong item, wrong size or wrong quantity'],
  'Missing Part of the Order': ['fa-box-open', 'Some items or accessories (faucet, cap…) are missing'], 'Water Quality Issue': ['fa-droplet', 'Water is dirty, smells or tastes bad'], 'Others': ['fa-lightbulb', 'Something else']};

async function api(body, form) {
  const r = await fetch('../Order/return_actions.php', form ? {method: 'POST', body: form} : {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
  const t = await r.text(); try { return JSON.parse(t); } catch (e) { return {success: false, message: 'Server error. Please try again.'}; }
}
async function init() {
  const [meta, el] = await Promise.all([api({action: 'meta'}), api({action: 'eligible', order_number: ORDER})]);
  if (!el.success) { app.innerHTML = box(`<p class="text-red-600">${esc(el.message)}</p>`); return; }
  if (!el.eligible) { app.innerHTML = box(`<p class="text-amber-700"><i class="fas fa-exclamation-triangle mr-2"></i>${esc(el.message)}</p>`); return; }
  S.reasons = meta.reasons; S.items = el.items.map(i => ({...i, sel: false, qty: i.available}));
  if (!S.items.some(i => i.available > 0)) { app.innerHTML = box('<p class="text-amber-700">All items of this order were already returned or have an open request.</p>'); return; }
  step1();
}
const box = h => `<div class="bg-white rounded-2xl shadow-sm border p-5">${h}</div>`;

function step1() {
  app.innerHTML = box(`<h2 class="text-lg font-semibold mb-1">What happened to your order?</h2><p class="text-xs text-gray-500 mb-4">Order #${esc(ORDER)}</p>` +
    Object.keys(S.reasons).map(c => `<button onclick="pickCat('${esc(c).replace(/'/g, '&#39;')}')" class="w-full flex items-center gap-4 text-left py-4 border-b last:border-0 hover:bg-gray-50">
      <i class="fas ${(CAT_ICON[c] || ['fa-circle'])[0]} text-orange-500 text-xl w-7 text-center"></i>
      <div class="flex-1"><div class="font-medium">${esc(c)}</div><div class="text-xs text-gray-500">${esc((CAT_ICON[c] || [0, ''])[1])}</div></div><i class="fas fa-chevron-right text-gray-400"></i></button>`).join(''));
}
function pickCat(c) {
  S.cat = c; S.reason = '';
  Swal.fire({title: 'Select Reason', showCloseButton: true, confirmButtonText: 'Next', confirmButtonColor: '#2563eb',
    html: '<div style="text-align:left">' + S.reasons[c].map(r => `<label style="display:flex;justify-content:space-between;align-items:center;padding:14px 4px;border-bottom:1px solid #e5e7eb;cursor:pointer"><span>${esc(r)}</span><input type="radio" name="rs" value="${esc(r)}" style="width:20px;height:20px"></label>`).join('') + '</div>',
    didOpen: () => { const b = Swal.getConfirmButton(); b.disabled = true; Swal.getPopup().querySelectorAll('input[name=rs]').forEach(i => i.onchange = () => b.disabled = false); },
    preConfirm: () => Swal.getPopup().querySelector('input[name=rs]:checked')?.value
  }).then(r => { if (r.isConfirmed && r.value) { S.reason = r.value; step3(); } });
}
function step3() {
  app.innerHTML = box(`
    <button onclick="step1()" class="text-blue-600 text-sm mb-3"><i class="fas fa-arrow-left mr-1"></i>Change reason</button>
    <div class="bg-orange-50 rounded-lg p-3 text-sm mb-4"><b>${esc(S.cat)}</b><br>${esc(S.reason)}</div>
    <h3 class="font-semibold mb-2">Items to return</h3>
    <div id="items" class="mb-4">${S.items.map((i, n) => `
      <div class="flex items-center gap-3 py-2 border-b last:border-0 ${i.available ? '' : 'opacity-40'}">
        <input type="checkbox" ${i.available ? '' : 'disabled'} onchange="S.items[${n}].sel=this.checked;calc()" class="w-5 h-5">
        <div class="flex-1 text-sm"><div class="font-medium">${esc(i.name)}</div><div class="text-xs text-gray-500">${peso(i.line_unit)} each · ordered ${i.quantity}${i.available < i.quantity ? ' · ' + i.available + ' returnable' : ''}</div></div>
        <input type="number" min="1" max="${i.available}" value="${i.qty}" ${i.available ? '' : 'disabled'} onchange="S.items[${n}].qty=Math.max(1,Math.min(${i.available},+this.value||1));this.value=S.items[${n}].qty;calc()" class="w-16 border rounded px-2 py-1 text-center text-sm">
      </div>`).join('')}</div>
    <h3 class="font-semibold mb-2">What do you want?</h3>
    <div class="grid grid-cols-2 gap-3 mb-4 text-sm">
      <label class="border rounded-xl p-3 cursor-pointer"><input type="radio" name="res" value="refund" checked onchange="S.resolution='refund';calc()"> <b>Return &amp; Refund</b><div class="text-xs text-gray-500 mt-1">Cash refund (Cash on Delivery)</div></label>
      <label class="border rounded-xl p-3 cursor-pointer"><input type="radio" name="res" value="replacement" onchange="S.resolution='replacement';calc()"> <b>Return &amp; Change</b><div class="text-xs text-gray-500 mt-1">Replace the item / redo the refill</div></label></div>
    <h3 class="font-semibold mb-1">Description <span class="text-red-500">*</span></h3>
    <textarea id="desc" maxlength="2000" rows="3" class="w-full border rounded-xl px-3 py-2 text-sm mb-4" placeholder="Describe the problem you faced"></textarea>
    <h3 class="font-semibold mb-1">Photos <span class="text-red-500">*</span> <span class="text-xs font-normal text-gray-500">(<span id="pc">0</span>/6 · max 5MB each)</span></h3>
    <div id="thumbs" class="flex flex-wrap gap-2 mb-1"></div>
    <input id="file" type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden" onchange="addPhotos(this.files);this.value=''">
    <p class="text-xs text-gray-500 mb-4">* Add a clear photo showing the problem (the gallon/product received, or the water if it is not clean).</p>
    <div class="flex items-center justify-between border-t pt-4">
      <div><div class="text-xs text-gray-500">Total refund</div><div id="tot" class="text-2xl font-bold text-orange-600">₱0.00</div></div>
      <button id="sub" onclick="submitReturn()" class="bg-orange-500 hover:bg-orange-600 text-white px-8 py-3 rounded-xl font-medium">Submit</button>
    </div>`);
  renderThumbs(); calc();
}
function calc() {
  const t = S.items.filter(i => i.sel).reduce((a, i) => a + i.qty * i.line_unit, 0);
  document.getElementById('tot').textContent = S.resolution === 'refund' ? peso(t) : 'No cash refund (replacement)';
}
function addPhotos(files) {
  for (const f of files) {
    if (S.photos.length >= 6) { Swal.fire({icon: 'info', title: 'Maximum of 6 photos'}); break; }
    if (f.size > 5 * 1024 * 1024) { Swal.fire({icon: 'warning', title: 'Photo too large', text: f.name + ' is over 5MB.'}); continue; }
    S.photos.push(f);
  }
  renderThumbs();
}
function renderThumbs() {
  document.getElementById('pc').textContent = S.photos.length;
  document.getElementById('thumbs').innerHTML = S.photos.map((f, n) => `<div class="relative"><img src="${URL.createObjectURL(f)}" class="w-20 h-20 object-cover rounded-lg border">
    <button onclick="S.photos.splice(${n},1);renderThumbs()" class="absolute -top-2 -right-2 bg-red-500 text-white rounded-full w-5 h-5 text-xs">×</button></div>`).join('') +
    (S.photos.length < 6 ? `<button onclick="document.getElementById('file').click()" class="w-20 h-20 border-2 border-dashed rounded-lg text-gray-400 text-xs"><i class="fas fa-camera text-xl block mb-1"></i>Add Photo</button>` : '');
}
async function submitReturn() {
  const items = S.items.filter(i => i.sel).map(i => ({item_id: i.item_id, qty: i.qty}));
  const desc = document.getElementById('desc').value.trim();
  if (!items.length) return Swal.fire({icon: 'warning', title: 'Select item(s)', text: 'Tick the item(s) you want to return.'});
  if (desc.length < 5) return Swal.fire({icon: 'warning', title: 'Description required', text: 'Please describe the problem you faced.'});
  if (!S.photos.length) return Swal.fire({icon: 'warning', title: 'Photo required', text: 'Please add at least one clear photo.'});
  const fd = new FormData();
  fd.append('action', 'create_customer'); fd.append('order_number', ORDER); fd.append('category', S.cat); fd.append('reason', S.reason);
  fd.append('description', desc); fd.append('resolution', S.resolution); fd.append('items', JSON.stringify(items));
  S.photos.forEach(f => fd.append('photos[]', f));
  const btn = document.getElementById('sub'); btn.disabled = true; btn.textContent = 'Submitting…';
  const d = await api(null, fd);
  if (!d.success) { btn.disabled = false; btn.textContent = 'Submit'; return Swal.fire({icon: 'error', title: 'Could not submit', text: d.message}); }
  Swal.fire({icon: 'success', title: 'Request submitted', text: 'Reference ' + d.return_number + '. We will review it and notify you.'}).then(() => location.href = 'my_orders.php#returns');
}
init();
</script>
</body></html>
