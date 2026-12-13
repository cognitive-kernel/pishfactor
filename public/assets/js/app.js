(() => {
  const $ = (id) => document.getElementById(id);
  const base = window.APP_BASE_PATH || '';
  const api = (path) => base + path;
  const state = { items: [], sellerSettings: {} };
  const money = (value) => new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(Number(value || 0));
  const displayProductDate = (value) => {
    const date = String(value ?? '').trim();
    if (!date) return '—';
    if (/^\d{4}-\d{2}-\d{2}$/.test(date)) {
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {year:'numeric', month:'2-digit', day:'2-digit'}).format(new Date(date + 'T12:00:00'));
    }
    return date;
  };
  const message = (text, type = '') => { $('message').textContent = text; $('message').className = type; };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  async function request(path, options = {}) {
    const response = await fetch(api(path), { headers: {'Content-Type':'application/json', ...(options.headers || {})}, ...options });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'خطا در ارتباط با سرور');
    return data;
  }

  function calculateTotals() {
    const subtotal = state.items.reduce((sum, item) => sum + item.quantity * item.unit_price, 0);
    const discount = Math.min(subtotal, Math.max(0, Number($('discountAmount').value || 0)));
    const rate = Math.max(0, Math.min(100, Number($('taxRate').value || 0)));
    const tax = (subtotal - discount) * rate / 100;
    const freight = Math.max(0, Number($('freightAmount').value || 0));
    return { subtotal, discount, tax, freight, total: subtotal - discount + tax + freight, rate };
  }

  function setting(camel, snake) {
    return state.sellerSettings[camel] ?? state.sellerSettings[snake] ?? '';
  }

  function renderPreview() {
    const t = calculateTotals();
    const sellerName = setting('CompanyName', 'company_name') || 'نام فروشنده';
    const showSeller = setting('ShowSellerDetails', 'show_seller_details') !== false &&
      setting('ShowSellerDetails', 'show_seller_details') !== 0 &&
      setting('ShowSellerDetails', 'show_seller_details') !== '0';
    $('previewSellerName').textContent = sellerName;
    $('previewDate').textContent = 'تاریخ: ' + displayProductDate($('invoiceDate').value);
    $('previewCustomerName').textContent = $('customerName').value.trim() || '—';
    $('previewCustomerId').textContent = $('customerNationalId').value.trim() || '—';
    $('previewCustomerPhone').textContent = $('customerPhone').value.trim() || '—';
    $('previewCustomerAddress').textContent = $('customerAddress').value.trim() || '—';
    $('previewNotes').textContent = $('notes').value.trim() || '—';

    const sellerFields = [
      ['کد اقتصادی', setting('EconomicCode', 'economic_code')],
      ['شناسه ملی', setting('NationalId', 'national_id')],
      ['شماره ثبت', setting('RegistrationNumber', 'registration_number')],
      ['تلفن', setting('Phone', 'phone')],
      ['نشانی', setting('Address', 'address')]
    ].filter(([, value]) => value);
    $('previewSellerDetails').hidden = !showSeller || sellerFields.length === 0;
    $('previewSellerDetails').innerHTML = showSeller ? sellerFields.map(([label, value]) =>
      '<span><b>' + label + ':</b> ' + escapeHtml(value) + '</span>'
    ).join('') : '';

    $('previewItems').innerHTML = state.items.length ? state.items.map((item, index) =>
      '<tr><td>' + (index + 1) + '</td><td>' + escapeHtml(item.product_name) +
      '<small>' + escapeHtml(item.product_code) + '</small></td><td>' + money(item.quantity) +
      '</td><td>' + escapeHtml(item.unit || '—') + '</td><td>' + money(item.unit_price) +
      '</td><td>' + money(item.quantity * item.unit_price) + '</td></tr>'
    ).join('') : '<tr><td colspan="6" class="paper-empty">اقلام پیش‌فاکتور پس از افزودن کالا نمایش داده می‌شوند.</td></tr>';

    $('previewSubtotal').textContent = money(t.subtotal);
    $('previewDiscount').textContent = money(t.discount);
    $('previewTax').textContent = money(t.tax);
    $('previewFreight').textContent = money(t.freight);
    $('previewTotal').textContent = money(t.total);
  }

  function totals() {
    const t = calculateTotals();
    $('subtotal').textContent = money(t.subtotal);
    $('taxAmount').textContent = money(t.tax);
    $('freightDisplay').textContent = money(t.freight);
    $('totalAmount').textContent = money(t.total);
    renderPreview();
  }

  function renderItems() {
    const body = $('invoiceItems');
    if (!state.items.length) {
      body.innerHTML = '<tr><td colspan="8" class="muted">هنوز کالایی اضافه نشده است.</td></tr>';
      totals(); return;
    }
    body.innerHTML = state.items.map((item, index) => `<tr>
      <td>${escapeHtml(item.product_code)}</td><td>${escapeHtml(item.product_name)}</td>
      <td class="muted">نامشخص</td>
      <td><input data-index="${index}" data-field="quantity" type="number" min="0.001" step="0.001" value="${item.quantity}"></td>
      <td>${escapeHtml(item.unit || '—')}</td>
      <td><input data-index="${index}" data-field="unit_price" type="number" min="0" step="0.01" value="${item.unit_price}"></td>
      <td data-line-total="${index}">${money(item.quantity * item.unit_price)}</td>
      <td><button class="danger" data-remove="${index}">حذف</button></td></tr>`).join('');
    totals();
  }

  $('invoiceItems').addEventListener('input', (event) => {
    const field = event.target.dataset.field;
    if (!field) return;
    const index = Number(event.target.dataset.index);
    const value = Number(event.target.value);
    if (!Number.isFinite(value) || value < (field === 'quantity' ? 0.001 : 0)) return;
    state.items[index][field] = value;
    const line = document.querySelector('[data-line-total="' + index + '"]');
    if (line) line.textContent = money(state.items[index].quantity * state.items[index].unit_price);
    totals();
  });
  $('invoiceItems').addEventListener('change', (event) => {
    const field = event.target.dataset.field;
    if (!field) return;
    const index = Number(event.target.dataset.index);
    const value = Number(event.target.value);
    if (!Number.isFinite(value) || value <= (field === 'quantity' ? 0 : -1)) return;
    state.items[index][field] = value;
    renderItems();
  });
  $('invoiceItems').addEventListener('click', (event) => {
    if (event.target.dataset.remove === undefined) return;
    state.items.splice(Number(event.target.dataset.remove), 1); renderItems();
  });

  let searchTimer;
  $('productSearch').addEventListener('input', () => {
    clearTimeout(searchTimer);
    const term = $('productSearch').value.trim();
    if (term.length < 2) { $('searchResults').innerHTML = ''; $('searchStatus').textContent = ''; return; }
    searchTimer = setTimeout(async () => {
      $('searchStatus').textContent = 'در حال جستجو...';
      try {
        const data = await request('/api/products?q=' + encodeURIComponent(term));
        const items = Array.isArray(data?.items) ? data.items : [];
        $('searchResults').innerHTML = items.map(item => `<div class="result">
          <div><strong>${escapeHtml(item.ProductName)}</strong><br><small>${escapeHtml(item.ProductCode)} | آخرین قیمت: ${money(item.UnitPrice)} | تاریخ: ${escapeHtml(displayProductDate(item.PriceDate))}</small></div>
          <button data-add="${escapeHtml(item.ProductCode)}" data-name="${escapeHtml(item.ProductName)}" data-price="${Number(item.UnitPrice)}">افزودن</button>
        </div>`).join('') || '<p class="muted">کالایی پیدا نشد.</p>';
        $('searchStatus').textContent = '';
      } catch (error) { $('searchStatus').textContent = error.message; }
    }, 350);
  });
  $('searchResults').addEventListener('click', (event) => {
    const button = event.target.closest('[data-add]');
    if (!button) return;
    state.items.push({product_code:button.dataset.add, product_name:button.dataset.name, unit:'', quantity:1, unit_price:Number(button.dataset.price || 0)});
    renderItems();
  });
  ['discountAmount','taxRate','freightAmount'].forEach(id => $(id).addEventListener('input', totals));
  ['customerName','customerNationalId','customerPhone','customerAddress','invoiceDate','notes'].forEach(id => $(id).addEventListener('input', renderPreview));
  $('invoiceDate').value = new Date().toISOString().slice(0,10);

  $('saveInvoice').addEventListener('click', async () => {
    if (!state.items.length) { message('ابتدا کالا اضافه کنید.', 'error'); return; }
    const payload = {
      invoice_date:$('invoiceDate').value, customer_name:$('customerName').value,
      customer_national_id:$('customerNationalId').value, customer_phone:$('customerPhone').value,
      customer_address:$('customerAddress').value, notes:$('notes').value,
      discount_amount:Number($('discountAmount').value || 0), tax_rate:Number($('taxRate').value || 0),
      freight_amount:Number($('freightAmount').value || 0),
      items:state.items
    };
    try {
      const result = await request('/api/invoices', {method:'POST', body:JSON.stringify(payload)});
      message('پیش‌فاکتور با شماره داخلی ' + result.invoice_id + ' ثبت شد.', 'success');
    } catch (error) { message(error.message, 'error'); }
  });
  $('printInvoice').addEventListener('click', async () => {
    try {
      const response = await request('/api/settings');
      state.sellerSettings = response.settings || {};
      renderPreview();
      window.print();
    } catch (error) {
      message('دریافت تنظیمات فروشنده برای چاپ ناموفق بود: ' + error.message, 'error');
    }
  });

  $('settingsButton').addEventListener('click', async () => {
    try {
      const data = await request('/api/settings');
      state.sellerSettings = data.settings || {};
      renderPreview();
      const form = $('settingsForm');
      Object.entries(data.settings || {}).forEach(([key, value]) => {
        const fieldName = key.replace(/[A-Z]/g, c => '_' + c.toLowerCase()).replace(/^_/, '');
        const field = form.elements[fieldName];
        if (field) {
          if (field.type === 'checkbox') field.checked = value === true || value === 1 || value === '1';
          else field.value = value || '';
        }
      });
      $('settingsDialog').showModal();
    } catch (error) { message(error.message, 'error'); }
  });
  $('saveSettings').addEventListener('click', async () => {
    const form = $('settingsForm');
    const data = Object.fromEntries(new FormData(form).entries());
    data.show_seller_details = form.elements.show_seller_details.checked;
    try {
      await request('/api/settings', {method:'POST', body:JSON.stringify(data)});
      state.sellerSettings = data;
      $('settingsDialog').close(); renderPreview(); message('تنظیمات فروشنده ذخیره شد.', 'success');
    } catch (error) { message(error.message, 'error'); }
  });

  const localProductDialog = $('localProductDialog');
  const localProductForm = $('localProductForm');
  $('localProductButton').addEventListener('click', () => {
    localProductForm.reset();
    localProductForm.elements.registration_date.value = new Date().toISOString().slice(0, 10);
    localProductForm.elements.product_code.readOnly = false;
    localProductForm.elements.product_name.readOnly = false;
    $('localProductSearch').value = '';
    $('localProductSearchResults').innerHTML = '';
    $('localProductMessage').textContent = '';
    localProductDialog.showModal();
  });
  $('cancelLocalProduct').addEventListener('click', () => localProductDialog.close());

  let localProductSearchTimer;
  $('localProductSearch').addEventListener('input', () => {
    clearTimeout(localProductSearchTimer);
    const term = $('localProductSearch').value.trim();
    if (!term) { $('localProductSearchResults').innerHTML = ''; return; }
    localProductSearchTimer = setTimeout(async () => {
      try {
        const data = await request('/api/local-products?q=' + encodeURIComponent(term));
        const items = Array.isArray(data?.items) ? data.items : [];
        $('localProductSearchResults').innerHTML = items.length ? items.map(item =>
          '<div class="result"><div><strong>' + escapeHtml(item.ProductName) + '</strong><small>' +
          escapeHtml(item.ProductCode) + ' · آخرین قیمت: ' + money(item.UnitPrice) + ' ریال · تاریخ: ' +
          escapeHtml(displayProductDate(item.PriceDate)) + '</small></div><button type="button" data-select-local="' +
          escapeHtml(item.ProductCode) + '" data-name="' + escapeHtml(item.ProductName) + '" data-price="' +
          Number(item.UnitPrice) + '">ویرایش قیمت</button></div>'
        ).join('') : '<p class="muted">کالای ثبت‌شده‌ای پیدا نشد.</p>';
      } catch (error) {
        $('localProductSearchResults').innerHTML = '<p class="error">' + escapeHtml(error.message) + '</p>';
      }
    }, 250);
  });
  $('localProductSearchResults').addEventListener('click', (event) => {
    const button = event.target.closest('[data-select-local]');
    if (!button) return;
    localProductForm.elements.product_code.value = button.dataset.selectLocal;
    localProductForm.elements.product_name.value = button.dataset.name;
    localProductForm.elements.unit_price.value = button.dataset.price;
    localProductForm.elements.product_code.readOnly = true;
    localProductForm.elements.product_name.readOnly = true;
    $('localProductMessage').textContent = 'کالا انتخاب شد؛ قیمت جدید و تاریخ ثبت را وارد کنید.';
    $('localProductSearchResults').innerHTML = '';
  });
  $('saveLocalProduct').addEventListener('click', async () => {
    if (!localProductForm.reportValidity()) return;
    const data = Object.fromEntries(new FormData(localProductForm).entries());
    data.unit_price = Number(data.unit_price);
    try {
      await request('/api/local-products', {method:'POST', body:JSON.stringify(data)});
      localProductDialog.close();
      $('productSearch').value = data.product_code;
      $('productSearch').dispatchEvent(new Event('input'));
      message('کالا و سابقه قیمت با موفقیت ثبت شد.', 'success');
    } catch (error) {
      $('localProductMessage').textContent = error.message;
      $('localProductMessage').className = 'error';
    }
  });

  renderItems();
  renderPreview();
  request('/api/settings').then((data) => {
    state.sellerSettings = data.settings || {};
    renderPreview();
  }).catch(() => {
    // The editor and live calculations remain usable if seller settings are unavailable.
  });
})();
