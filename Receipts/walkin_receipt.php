<?php
// Receipts/walkin_receipt.php - Walk-in (POS) Official Receipt
// Opens as: Receipts/walkin_receipt.php?order_id=123
// Loads from DB via walkin_receipt_backend.php, so it can be re-printed anytime.
// Print: 80mm thermal layout. Normal screen: centered A4-friendly card.
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Walk-in Receipt | RCH Water</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  body{font-family:'Poppins',sans-serif;}
  .receipt{width:80mm;max-width:calc(100vw - 24px);}
  @media print{
    body{background:#fff !important;}
    .no-print{display:none !important;}
    .receipt{width:80mm;max-width:80mm;box-shadow:none !important;border:none !important;margin:0 !important;padding:0 !important;}
    @page{size:80mm auto;margin:0;}
  }
</style>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col items-center py-6">
  <div class="no-print w-[80mm] max-w-[calc(100vw-24px)] flex gap-2 mb-4">
    <button onclick="history.back()" class="flex-1 bg-white border py-2 rounded-lg font-semibold text-sm">← Back</button>
    <button onclick="window.print()" class="flex-1 bg-blue-600 text-white py-2 rounded-lg font-semibold text-sm">🖨 Print Receipt</button>
    <a href="../Admin/admin_pos.php" class="flex-1 text-center bg-green-600 text-white py-2 rounded-lg font-semibold text-sm">New Sale</a>
  </div>

  <div id="receipt" class="receipt bg-white shadow-lg rounded-lg p-4 text-[12px] leading-relaxed text-gray-900">
    <div class="text-center border-b-2 border-dashed pb-3 mb-3">
      <h1 class="text-xl font-bold text-blue-600">RCH WATER</h1>
      <p class="text-gray-600">Official Receipt — Walk-in</p>
      <p class="text-gray-500">RCH Water Refilling Station, Lipa City</p>
    </div>
    <div class="grid grid-cols-[110px_1fr] gap-y-1 mb-3">
      <span class="text-gray-500">Date:</span><span id="r-date">Loading...</span>
      <span class="text-gray-500">Transaction:</span><span id="r-txn" class="font-semibold">-</span>
      <span class="text-gray-500">Order ID:</span><span id="r-order">-</span>
      <span class="text-gray-500">Customer:</span><span id="r-customer">-</span>
      <span class="text-gray-500">Cashier:</span><span id="r-cashier">-</span>
      <span class="text-gray-500">Payment:</span><span>Cash (Walk-in)</span>
    </div>
    <div class="border-t-2 border-b-2 border-dashed py-2">
      <table class="w-full"><tbody id="r-items"></tbody></table>
    </div>
    <table class="w-full mt-3">
      <tr><td>Subtotal:</td><td class="text-right" id="r-subtotal">₱0.00</td></tr>
      <tr class="font-bold text-base"><td class="py-1">TOTAL:</td><td class="text-right text-blue-600 py-1" id="r-total">₱0.00</td></tr>
      <tr><td>Cash:</td><td class="text-right" id="r-paid">₱0.00</td></tr>
      <tr class="font-bold text-green-600"><td>Change:</td><td class="text-right" id="r-change">₱0.00</td></tr>
    </table>
    <div class="text-center border-t-2 border-dashed mt-4 pt-3 text-gray-600">
      <p class="font-semibold text-gray-800">Thank you for your purchase!</p><p>Please come again.</p>
    </div>
  </div>
  <p id="r-error" class="no-print hidden mt-4 text-red-600 bg-red-50 border border-red-200 px-4 py-2 rounded-lg text-sm"></p>
<script>
const params = new URLSearchParams(location.search);
const orderId = params.get('order_id');
const peso = n => '₱' + (parseFloat(n||0)).toFixed(2);
if(!orderId){ document.getElementById('r-error').textContent='Missing order_id. Open this page as walkin_receipt.php?order_id=123'; document.getElementById('r-error').classList.remove('hidden'); }
else fetch('walkin_receipt_backend.php?order_id='+encodeURIComponent(orderId)).then(r=>r.json()).then(d=>{
  if(!d.success){ document.getElementById('r-error').textContent=d.error||'Order not found'; document.getElementById('r-error').classList.remove('hidden'); return; }
  const o=d.order;
  document.getElementById('r-date').textContent = new Date(o.created_at).toLocaleString('en-US',{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'});
  document.getElementById('r-txn').textContent = o.transaction_number;
  document.getElementById('r-order').textContent = o.order_id;
  document.getElementById('r-customer').textContent = o.customer_name || 'Walk-in Customer';
  document.getElementById('r-cashier').textContent = o.cashier_name || 'Admin';
  document.getElementById('r-items').innerHTML = d.items.map(i=>`<tr><td colspan="3" class="pt-2 font-semibold">${i.item_name}</td></tr><tr><td>${i.quantity} x</td><td>${peso(i.unit_price)}</td><td class="text-right font-semibold">${peso(i.subtotal)}</td></tr>`).join('') || '<tr><td>No items</td></tr>';
  document.getElementById('r-subtotal').textContent = peso(d.subtotal);
  document.getElementById('r-total').textContent = peso(o.total_amount);
  document.getElementById('r-paid').textContent = peso(o.amount_paid);
  document.getElementById('r-change').textContent = peso(o.change_amount);
}).catch(()=>{ document.getElementById('r-error').textContent='Failed to load receipt.'; document.getElementById('r-error').classList.remove('hidden'); });
</script>
</body>
</html>
