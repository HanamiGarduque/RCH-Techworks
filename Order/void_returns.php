<?php
// Order/void_returns.php - Admin: POS sales (void / return), return requests, void log.
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');
require_once '../Database/db_connection.php';
$db = (new Database())->getConnect();

$tab = in_array($_GET['tab'] ?? '', ['sales', 'returns', 'voids'], true) ? $_GET['tab'] : 'sales';

// POS sales (last 30 days) with item-level state
$sales = $db->query("SELECT o.order_id, o.order_number, o.customer_name, o.total_amount, o.voided_amount, o.refunded_amount,
                            o.order_status, o.created_at,
                            DATE(o.created_at) = CURDATE() AS is_today,
                            o.created_at >= NOW() - INTERVAL 7 DAY AS in_return_window
                     FROM orders o
                     WHERE o.transaction_type = 'walk_in' AND o.created_at >= NOW() - INTERVAL 30 DAY
                     ORDER BY o.created_at DESC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);

$returns = $db->query("SELECT r.return_id, r.return_number, r.order_number, r.source, r.customer_name, r.request_type, r.reason,
                              r.resolution, r.status, r.refund_amount, r.created_at,
                              (SELECT COALESCE(SUM(quantity),0) FROM order_return_items WHERE return_id = r.return_id) AS qty
                       FROM order_returns r ORDER BY FIELD(r.status,'requested','approved','completed','rejected','cancelled'), r.created_at DESC
                       LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
$pendingCount = 0; foreach ($returns as $r) if ($r['status'] === 'requested') $pendingCount++;

$voids = $db->query("SELECT v.void_id, v.source, v.order_number, v.void_amount, v.is_full_void, v.created_at, u.name AS admin_name,
                            (SELECT GROUP_CONCAT(CONCAT(quantity,' x ',item_name) SEPARATOR ', ') FROM order_void_items WHERE void_id = v.void_id) AS items
                     FROM order_voids v LEFT JOIN users u ON u.user_id = v.voided_by
                     ORDER BY v.created_at DESC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);

function saleBadge(array $s): array {
    if ($s['order_status'] === 'voided') return ['Voided', 'bg-red-100 text-red-700'];
    if ((float)$s['voided_amount'] > 0)  return ['Partially Voided', 'bg-orange-100 text-orange-700'];
    if ((float)$s['refunded_amount'] > 0) return ['Refunded (partial)', 'bg-purple-100 text-purple-700'];
    return ['Completed', 'bg-green-100 text-green-700'];
}
$retBadge = ['requested' => 'bg-yellow-100 text-yellow-700', 'approved' => 'bg-blue-100 text-blue-700', 'completed' => 'bg-green-100 text-green-700',
             'rejected' => 'bg-red-100 text-red-700', 'cancelled' => 'bg-gray-100 text-gray-600'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Voids &amp; Returns - RCH Water</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>body{font-family:'Poppins',sans-serif}.tabbtn.active{background:#2563eb;color:#fff}.modal-bg{background:rgba(0,0,0,.5)}</style>
</head>
<body class="bg-gray-50">
<div class="flex h-screen overflow-hidden">
<script src="../Admin/includes/sidebar.js"></script>
<div class="flex-1 ml-20 flex flex-col overflow-hidden">
<?php $pageTitle = "Voids & Returns"; $pageSubtitle = "Void same-day sales and process return / refund requests."; include '../Admin/includes/header.php'; ?>
<div class="flex-1 overflow-y-auto p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex gap-2 p-1 bg-white border rounded-xl">
      <button class="tabbtn px-5 py-2 rounded-lg text-sm font-medium" data-tab="sales"><i class="fas fa-cash-register mr-2"></i>POS Sales</button>
      <button class="tabbtn px-5 py-2 rounded-lg text-sm font-medium" data-tab="returns"><i class="fas fa-undo mr-2"></i>Return Requests
        <?php if ($pendingCount): ?><span class="ml-1 bg-red-500 text-white text-xs rounded-full px-2 py-0.5"><?= $pendingCount ?></span><?php endif; ?></button>
      <button class="tabbtn px-5 py-2 rounded-lg text-sm font-medium" data-tab="voids"><i class="fas fa-ban mr-2"></i>Void Log</button>
    </div>
    <button onclick="openReturnModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-medium shadow"><i class="fas fa-plus mr-2"></i>New Walk-in Return</button>
  </div>

  <!-- POS SALES -->
  <div id="tab-sales" class="tab bg-white rounded-xl border overflow-hidden">
    <div class="p-4 border-b"><input id="saleSearch" placeholder="Search transaction # or customer..." class="w-full md:w-80 px-4 py-2 border rounded-lg text-sm"></div>
    <div class="overflow-x-auto"><table class="min-w-full text-sm">
      <thead class="bg-blue-50 text-gray-700"><tr>
        <th class="px-4 py-3 text-left">Transaction #</th><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Customer</th>
        <th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-center">Status</th><th class="px-4 py-3 text-center">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($sales as $s): [$lbl, $cls] = saleBadge($s); $done = in_array($s['order_status'], ['voided'], true); ?>
        <tr class="border-t sale-row hover:bg-gray-50" data-q="<?= htmlspecialchars(strtolower($s['order_number'] . ' ' . $s['customer_name'])) ?>">
          <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($s['order_number']) ?></td>
          <td class="px-4 py-3"><?= date('M d, Y h:i A', strtotime($s['created_at'])) ?></td>
          <td class="px-4 py-3"><?= htmlspecialchars($s['customer_name'] ?: 'Walk-in Customer') ?></td>
          <td class="px-4 py-3 text-right font-semibold">₱<?= number_format($s['total_amount'], 2) ?></td>
          <td class="px-4 py-3 text-center"><span class="px-3 py-1 rounded-full text-xs font-semibold <?= $cls ?>"><?= $lbl ?></span></td>
          <td class="px-4 py-3 text-center whitespace-nowrap">
            <?php if (!$done && $s['order_status'] === 'completed' && $s['is_today']): ?>
              <button onclick="openVoid('pos', <?= (int)$s['order_id'] ?>, () => location.href='?tab=voids')" class="bg-red-500 hover:bg-red-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium"><i class="fas fa-ban mr-1"></i>Void</button>
            <?php endif; ?>
            <?php if (!$done && $s['order_status'] === 'completed' && $s['in_return_window']): ?>
              <button onclick="openReturnModal('<?= htmlspecialchars($s['order_number'], ENT_QUOTES) ?>')" class="bg-amber-500 hover:bg-amber-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium"><i class="fas fa-undo mr-1"></i>Return</button>
            <?php endif; ?>
          </td></tr>
      <?php endforeach; if (!$sales): ?><tr><td colspan="6" class="text-center py-10 text-gray-400">No POS sales in the last 30 days.</td></tr><?php endif; ?>
      </tbody></table></div>
    <p class="p-3 text-xs text-gray-500">Void: same day only. Return: within 7 days. Online orders can be voided from their Order Details page; online orders can also be returned through "New Walk-in Return" by entering the order number.</p>
  </div>

  <!-- RETURNS -->
  <div id="tab-returns" class="tab hidden bg-white rounded-xl border overflow-hidden">
    <div class="overflow-x-auto"><table class="min-w-full text-sm">
      <thead class="bg-blue-50 text-gray-700"><tr>
        <th class="px-4 py-3 text-left">Return #</th><th class="px-4 py-3 text-left">Order #</th><th class="px-4 py-3 text-left">Customer</th>
        <th class="px-4 py-3 text-left">Reason</th><th class="px-4 py-3 text-center">Qty</th><th class="px-4 py-3 text-center">Solution</th>
        <th class="px-4 py-3 text-right">Refund</th><th class="px-4 py-3 text-center">Status</th><th class="px-4 py-3 text-center">Action</th></tr></thead>
      <tbody>
      <?php foreach ($returns as $r): ?>
        <tr class="border-t hover:bg-gray-50">
          <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($r['return_number']) ?><div class="text-xs text-gray-400"><?= date('M d, Y', strtotime($r['created_at'])) ?> · <?= $r['request_type'] === 'walk_in' ? 'Walk-in' : 'Online' ?></div></td>
          <td class="px-4 py-3"><?= htmlspecialchars($r['order_number']) ?></td>
          <td class="px-4 py-3"><?= htmlspecialchars($r['customer_name'] ?: 'Walk-in Customer') ?></td>
          <td class="px-4 py-3 max-w-xs"><?= htmlspecialchars($r['reason']) ?></td>
          <td class="px-4 py-3 text-center"><?= (int)$r['qty'] ?></td>
          <td class="px-4 py-3 text-center capitalize"><?= $r['resolution'] === 'refund' ? 'Return &amp; Refund' : 'Return &amp; Replace' ?></td>
          <td class="px-4 py-3 text-right"><?= $r['resolution'] === 'refund' ? '₱' . number_format($r['refund_amount'], 2) : '—' ?></td>
          <td class="px-4 py-3 text-center"><span class="px-3 py-1 rounded-full text-xs font-semibold capitalize <?= $retBadge[$r['status']] ?>"><?= $r['status'] ?></span></td>
          <td class="px-4 py-3 text-center"><button onclick="openReview(<?= (int)$r['return_id'] ?>)" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium"><?= in_array($r['status'], ['requested', 'approved'], true) ? 'Review' : 'View' ?></button></td>
        </tr>
      <?php endforeach; if (!$returns): ?><tr><td colspan="9" class="text-center py-10 text-gray-400">No return requests yet.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>

  <!-- VOIDS -->
  <div id="tab-voids" class="tab hidden bg-white rounded-xl border overflow-hidden">
    <div class="overflow-x-auto"><table class="min-w-full text-sm">
      <thead class="bg-blue-50 text-gray-700"><tr>
        <th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Order #</th><th class="px-4 py-3 text-left">Type</th>
        <th class="px-4 py-3 text-left">Items voided</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3 text-left">Voided by</th></tr></thead>
      <tbody>
      <?php foreach ($voids as $v): ?>
        <tr class="border-t"><td class="px-4 py-3"><?= date('M d, Y h:i A', strtotime($v['created_at'])) ?></td>
          <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($v['order_number']) ?> <span class="text-xs text-gray-400"><?= $v['source'] === 'pos' ? 'POS' : 'Online' ?></span></td>
          <td class="px-4 py-3"><?= $v['is_full_void'] ? 'Full void' : 'Partial void' ?></td>
          <td class="px-4 py-3 max-w-md"><?= htmlspecialchars($v['items'] ?? '') ?></td>
          <td class="px-4 py-3 text-right font-semibold text-red-600">₱<?= number_format($v['void_amount'], 2) ?></td>
          <td class="px-4 py-3"><?= htmlspecialchars($v['admin_name'] ?? '—') ?></td></tr>
      <?php endforeach; if (!$voids): ?><tr><td colspan="6" class="text-center py-10 text-gray-400">No voids recorded.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
</div></div></div>

<!-- Modal shell used by walk-in return + review -->
<div id="modal" class="fixed inset-0 modal-bg hidden items-center justify-center z-[60] p-4">
  <div class="bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] flex flex-col shadow-2xl">
    <div class="flex items-center justify-between px-6 py-4 border-b"><h2 id="modalTitle" class="text-lg font-semibold text-gray-800"></h2>
      <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600 text-xl"><i class="fas fa-times"></i></button></div>
    <div id="modalBody" class="p-6 overflow-y-auto"></div>
    <div id="modalFoot" class="px-6 py-4 border-t flex justify-end gap-2"></div>
  </div>
</div>

<script src="void_modal.js"></script>
<script>
const API_R = 'return_actions.php';
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const peso = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
async function post(url, body) {
  const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
  const t = await r.text(); try { return JSON.parse(t); } catch (e) { return {success: false, message: 'Server error (not JSON).'}; }
}
// ---- tabs
function showTab(t) {
  document.querySelectorAll('.tab').forEach(e => e.classList.add('hidden'));
  document.getElementById('tab-' + t).classList.remove('hidden');
  document.querySelectorAll('.tabbtn').forEach(b => b.classList.toggle('active', b.dataset.tab === t));
}
document.querySelectorAll('.tabbtn').forEach(b => b.onclick = () => showTab(b.dataset.tab));
showTab(<?= json_encode($tab) ?>);
document.getElementById('saleSearch').addEventListener('input', e => {
  const q = e.target.value.toLowerCase();
  document.querySelectorAll('.sale-row').forEach(r => r.style.display = r.dataset.q.includes(q) ? '' : 'none');
});
// ---- modal helpers
function openModal(title, body, foot) {
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalBody').innerHTML = body;
  document.getElementById('modalFoot').innerHTML = foot || '';
  const m = document.getElementById('modal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('modal'); m.classList.add('hidden'); m.classList.remove('flex'); }

// Void popup lives in void_modal.js (openVoid)

// ================= WALK-IN RETURN =================
let REASONS = {}, retOrder = null;
async function openReturnModal(orderNo) {
  if (!Object.keys(REASONS).length) { const m = await post(API_R, {action: 'meta'}); REASONS = m.reasons || {}; }
  retOrder = null;
  openModal('New Walk-in Return / Refund', `
    <p class="text-sm text-gray-500 mb-3">Ask the customer for their receipt (printed or emailed) and enter the transaction / order number on it.</p>
    <div class="flex gap-2"><input id="rNum" class="flex-1 border rounded-lg px-3 py-2 text-sm" placeholder="Transaction / Order number" value="${esc(orderNo || '')}">
      <button onclick="findOrder()" class="bg-blue-600 text-white px-4 rounded-lg text-sm">Find</button></div>
    <div id="rForm" class="mt-5"></div>`, '');
  if (orderNo) findOrder();
}
async function findOrder() {
  const num = document.getElementById('rNum').value.trim();
  const d = await post(API_R, {action: 'lookup', order_number: num});
  const box = document.getElementById('rForm');
  if (!d.success) { box.innerHTML = `<p class="text-red-600 text-sm">${esc(d.message)}</p>`; return; }
  if (!d.eligible) { box.innerHTML = `<p class="text-amber-600 text-sm"><i class="fas fa-exclamation-triangle mr-1"></i>${esc(d.message)}</p>`; return; }
  retOrder = d;
  const cats = Object.keys(REASONS).map(c => `<option>${esc(c)}</option>`).join('');
  const rows = d.items.map(i => `
    <tr class="border-t"><td class="py-2 pr-2">${esc(i.name)}<div class="text-xs text-gray-400">${peso(i.line_unit)} each · bought ${i.quantity}</div></td>
      <td class="py-2 text-center"><input type="number" min="0" max="${i.available}" value="0" ${i.available ? '' : 'disabled'} data-id="${i.item_id}" data-max="${i.available}" class="ret-qty w-16 border rounded px-2 py-1 text-center"></td>
      <td class="py-2 text-right">${i.is_service ? '<span class="text-xs text-gray-400">service – no stock</span>' :
        `<select data-cond="${i.item_id}" class="border rounded px-2 py-1 text-sm"><option value="resellable">Resellable → back to stock</option><option value="damaged">Damaged → Damaged stock</option></select>`}</td></tr>`).join('');
  box.innerHTML = `
    <div class="bg-blue-50 rounded-lg p-3 text-sm mb-4"><b>${esc(d.order_number)}</b> · ${esc(d.customer_name || 'Walk-in Customer')} · ${peso(d.total)} · ${esc(d.date)}</div>
    <table class="w-full text-sm mb-4"><thead><tr class="text-gray-500 text-left"><th>Item</th><th class="text-center">Return qty</th><th class="text-right">Condition (admin decides)</th></tr></thead><tbody>${rows}</tbody></table>
    <label class="text-sm font-medium">What happened?</label>
    <select id="rCat" class="w-full border rounded-lg px-3 py-2 text-sm mb-2" onchange="fillReasons()">${cats}</select>
    <select id="rReason" class="w-full border rounded-lg px-3 py-2 text-sm mb-2"></select>
    <textarea id="rDesc" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm mb-3" placeholder="Describe the problem (required for 'Others')"></textarea>
    <div class="flex gap-6 text-sm mb-3"><label><input type="radio" name="rRes" value="refund" checked> Return &amp; Refund (cash)</label>
      <label><input type="radio" name="rRes" value="replacement"> Return &amp; Replace / Change</label></div>
    <label class="flex items-center gap-2 text-sm"><input id="rReceipt" type="checkbox"> Customer presented the receipt (printed or emailed)</label>
    <div id="rTotal" class="text-right text-sm mt-3 text-gray-600"></div>`;
  fillReasons();
  box.querySelectorAll('.ret-qty,input[name=rRes]').forEach(e => e.addEventListener('input', calcRefund));
  document.getElementById('modalFoot').innerHTML = `<button onclick="closeModal()" class="px-4 py-2 rounded-lg border text-sm">Cancel</button>
    <button onclick="submitWalkin()" class="px-5 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-medium">Process Return</button>`;
}
function fillReasons() { document.getElementById('rReason').innerHTML = (REASONS[document.getElementById('rCat').value] || []).map(r => `<option>${esc(r)}</option>`).join(''); }
function calcRefund() {
  if (!retOrder) return;
  let t = 0; document.querySelectorAll('.ret-qty').forEach(i => { const it = retOrder.items.find(x => x.item_id == i.dataset.id); t += (+i.value || 0) * it.line_unit; });
  const refund = document.querySelector('input[name=rRes]:checked').value === 'refund';
  document.getElementById('rTotal').innerHTML = refund ? `Cash refund: <b class="text-lg text-green-600">${peso(t)}</b>` : 'Replacement – no cash refund';
}
async function submitWalkin() {
  const items = [...document.querySelectorAll('.ret-qty')].map(i => ({item_id: +i.dataset.id, qty: Math.min(+i.value || 0, +i.dataset.max)})).filter(i => i.qty > 0);
  if (!items.length) return Swal.fire({icon: 'warning', title: 'Select items', text: 'Enter the quantity to return.'});
  const conditions = {}; document.querySelectorAll('[data-cond]').forEach(s => conditions[s.dataset.cond] = s.value);
  const res = document.querySelector('input[name=rRes]:checked').value;
  const c = await Swal.fire({icon: 'question', title: 'Process this return?', text: 'Inventory will be updated based on the condition you chose.', showCancelButton: true, confirmButtonText: 'Yes, process', confirmButtonColor: '#16a34a'});
  if (!c.isConfirmed) return;
  const d = await post(API_R, {action: 'create_walkin', order_number: retOrder.order_number, category: document.getElementById('rCat').value, reason: document.getElementById('rReason').value,
    description: document.getElementById('rDesc').value, resolution: res, receipt_checked: document.getElementById('rReceipt').checked, items, conditions});
  if (!d.success) return Swal.fire({icon: 'error', title: 'Error', text: d.message});
  Swal.fire({icon: 'success', title: 'Return processed', text: d.refund ? 'Give the customer ' + peso(d.refund) + ' in cash.' : d.message}).then(() => location.href = '?tab=returns');
}

// ================= REVIEW (online requests / any return) =================
async function openReview(id) {
  const d = await post(API_R, {action: 'detail', return_id: id});
  if (!d.success) return Swal.fire({icon: 'error', title: 'Error', text: d.message});
  const r = d.return, st = r.status;
  const photos = d.photos.map(p => `<a href="../${esc(p)}" target="_blank"><img src="../${esc(p)}" class="w-24 h-24 object-cover rounded-lg border"></a>`).join('');
  const rows = d.items.map(i => {
    const svc = i.category === 'services';
    let cond = '';
    if (st === 'approved' && !svc) cond = `<select data-rcond="${i.return_item_id}" class="border rounded px-2 py-1 text-sm"><option value="">Select…</option><option value="resellable">Resellable → back to stock</option><option value="damaged">Damaged → Damaged stock</option></select>`;
    else if (svc) cond = '<span class="text-xs text-gray-400">service – no stock</span>';
    else cond = `<span class="text-xs capitalize">${esc(i.item_condition)}</span>`;
    return `<tr class="border-t"><td class="py-2">${esc(i.item_name)}</td><td class="py-2 text-center">${i.quantity}</td><td class="py-2 text-right">${peso(i.amount)}</td><td class="py-2 text-right">${cond}</td></tr>`;
  }).join('');
  let body = `<div class="text-sm space-y-1 mb-4">
      <div><b>${esc(r.return_number)}</b> · order <b>${esc(r.order_number)}</b> · ${esc(r.customer_name || 'Walk-in Customer')}</div>
      <div><span class="text-gray-500">Reason:</span> ${esc(r.category)} — ${esc(r.reason)}</div>
      ${r.description ? `<div><span class="text-gray-500">Details:</span> ${esc(r.description)}</div>` : ''}
      <div><span class="text-gray-500">Customer wants:</span> ${r.resolution === 'refund' ? 'Return &amp; Refund (cash)' : 'Return &amp; Replace'}</div>
      ${r.admin_note ? `<div><span class="text-gray-500">Admin note:</span> ${esc(r.admin_note)}</div>` : ''}
      <div><span class="text-gray-500">Status:</span> <b class="capitalize">${esc(st)}</b></div></div>
    <table class="w-full text-sm mb-4"><thead><tr class="text-gray-500 text-left"><th>Item</th><th class="text-center">Qty</th><th class="text-right">Amount</th><th class="text-right">Condition</th></tr></thead><tbody>${rows}</tbody></table>
    ${photos ? `<div class="mb-4"><div class="text-sm font-medium mb-2">Proof photos</div><div class="flex flex-wrap gap-2">${photos}</div></div>` : ''}`;
  let foot = '<button onclick="closeModal()" class="px-4 py-2 rounded-lg border text-sm">Close</button>';
  if (st === 'requested') {
    body += `<label class="text-sm font-medium">Solution</label>
      <select id="aRes" class="w-full border rounded-lg px-3 py-2 text-sm mb-2"><option value="refund" ${r.resolution === 'refund' ? 'selected' : ''}>Return &amp; Refund (cash)</option><option value="replacement" ${r.resolution === 'replacement' ? 'selected' : ''}>Return &amp; Replace / Change</option></select>
      <textarea id="aNote" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="Note to customer (required when rejecting)"></textarea>`;
    foot += `<button onclick="reviewAct('reject',${id})" class="px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm">Reject</button>
             <button onclick="reviewAct('approve',${id})" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm">Approve</button>`;
  } else if (st === 'approved') {
    body += `<div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-sm">When the item is back at the station, choose each item's condition and complete.
      ${r.resolution === 'refund' ? 'Hand the customer <b>' + peso(r.refund_amount) + '</b> in cash.' : 'Arrange the replacement / re-delivery.'}</div>`;
    foot += `<button onclick="completeReturn(${id})" class="px-5 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-medium">${r.resolution === 'refund' ? 'Mark Refunded' : 'Mark Replaced'}</button>`;
  }
  openModal('Return ' + r.return_number, body, foot);
}
async function reviewAct(act, id) {
  const note = document.getElementById('aNote').value.trim();
  if (act === 'reject' && !note) return Swal.fire({icon: 'warning', title: 'Reason needed', text: 'Please enter a rejection reason.'});
  const d = await post(API_R, {action: act, return_id: id, note, resolution: document.getElementById('aRes').value});
  if (!d.success) return Swal.fire({icon: 'error', title: 'Error', text: d.message});
  Swal.fire({icon: 'success', title: d.message}).then(() => location.href = '?tab=returns');
}
async function completeReturn(id) {
  const conditions = {}; let missing = false;
  document.querySelectorAll('[data-rcond]').forEach(s => { if (!s.value) missing = true; conditions[s.dataset.rcond] = s.value; });
  if (missing) return Swal.fire({icon: 'warning', title: 'Choose condition', text: 'Select Resellable or Damaged for every item.'});
  const d = await post(API_R, {action: 'complete', return_id: id, conditions});
  if (!d.success) return Swal.fire({icon: 'error', title: 'Error', text: d.message});
  Swal.fire({icon: 'success', title: d.message}).then(() => location.href = '?tab=returns');
}
<?php if (!empty($_GET['return_id'])): ?>openReview(<?= (int)$_GET['return_id'] ?>);<?php endif; ?>
<?php if (!empty($_GET['new_return'])): ?>openReturnModal(<?= json_encode((string)$_GET['new_return']) ?>);<?php endif; ?>
</script>
</body></html>
