// Shared cancel-order popup (preset reasons). Cancels immediately on "Done".
(function () {
  const CANCEL_REASONS = [
    'Ordered by mistake',
    'Wrong gallon type or size selected',
    'Wrong quantity ordered',
    'Need to change delivery address',
    'Need to change pickup/delivery schedule',
    'No one available to hand over/receive the gallons',
    'Still have enough water supply',
    'Found another refill station',
    'Pickup/delivery is taking too long',
    'Others'
  ];

  const css = document.createElement('style');
  css.textContent = `
    .cr-list{text-align:left;max-height:55vh;overflow-y:auto;margin-top:8px}
    .cr-item{display:flex;justify-content:space-between;align-items:center;padding:14px 4px;border-bottom:1px solid #e5e7eb;cursor:pointer;font-size:15px}
    .cr-item input{width:22px;height:22px;accent-color:#2563eb;cursor:pointer}
    #crOther{width:100%;margin:10px 0 0;font-size:14px}
  `;
  document.head.appendChild(css);

  window.openCancelReasonModal = function (orderNumber, onDone) {
    const items = CANCEL_REASONS.map(r =>
      `<label class="cr-item"><span>${r}</span><input type="radio" name="cancelReason" value="${r}"></label>`
    ).join('');

    Swal.fire({
      title: 'Select reason',
      html: `<div class="cr-list">${items}
               <div id="crOtherWrap" style="display:none">
                 <textarea id="crOther" class="swal2-textarea" maxlength="200" placeholder="Please specify your reason"></textarea>
               </div></div>`,
      showCloseButton: true,
      confirmButtonText: 'Done',
      confirmButtonColor: '#2563eb',
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: () => {
        const confirmBtn = Swal.getConfirmButton();
        confirmBtn.disabled = true;               // disabled until a reason is picked
        const popup = Swal.getPopup();
        popup.querySelectorAll('input[name="cancelReason"]').forEach(radio => {
          radio.addEventListener('change', () => {
            confirmBtn.disabled = false;
            popup.querySelector('#crOtherWrap').style.display = radio.value === 'Others' ? 'block' : 'none';
          });
        });
      },
      preConfirm: async () => {
        const popup = Swal.getPopup();
        const checked = popup.querySelector('input[name="cancelReason"]:checked');
        if (!checked) { Swal.showValidationMessage('Please select a reason'); return false; }

        let reason = checked.value;
        if (reason === 'Others') {
          const other = popup.querySelector('#crOther').value.trim();
          if (!other) { Swal.showValidationMessage('Please specify your reason'); return false; }
          reason = 'Others: ' + other;
        }

        try {
          const res = await fetch('../Order/customer_cancel_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_number: orderNumber, reason: reason })
          });
          const text = await res.text();
          let data;
          try { data = JSON.parse(text); }
          catch (e) { throw new Error('Server returned HTTP ' + res.status + ' - not JSON'); }
          if (!data.success) throw new Error(data.message || 'Failed to cancel order.');
          return data;
        } catch (err) {
          Swal.showValidationMessage(err.message);
          return false;
        }
      }
    }).then(result => {
      if (result.isConfirmed && result.value) {
        Swal.fire({ icon: 'success', title: 'Order Cancelled', text: 'Your order has been cancelled.', confirmButtonColor: '#2563eb' })
          .then(() => { if (typeof onDone === 'function') onDone(); });
      }
    });
  };
})();