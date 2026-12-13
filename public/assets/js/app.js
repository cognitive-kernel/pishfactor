(() => {
  const $ = (id) => document.getElementById(id);
  const base = window.APP_BASE_PATH || '';
  const api = (path) => base + path;
  const state = { items: [], company: {} };
  const money = (value) => new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(Number(value || 0));
  const message = (text, type = '') => { $('message').textContent = text; $('message').className = type; };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let datePicker = null;

  async function request(path, options = {}) {
    const response = await fetch(api(path), { headers: {'Content-Type':'application/json', ...(options.headers || {})}, ...options });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'خطا در ارتباط با سرور');
    return data;
  }

  function calculate() {
    const subtotal = state.items.reduce((sum, item) => sum + item.quantity * item.unit_price, 0);
    const discount = Math.min(subtotal, Math.max(0, Number($('discountAmount').value || 0)));
    const rate = Math.max(0, Math.min(100, Number($('taxRate').value || 0)));
    const tax = (subtotal - discount) * rate / 100;
    return { subtotal, discount, tax, total: subtotal - discount + tax };
  }

  function totals() {
    const values = calculate();
    $('subtotal').textContent = money(values.subtotal);
    $('taxAmount').textContent = money(values.tax);
    $('totalAmount').textContent = money(values.total);
    $('previewSubtotal').textContent = money(values.subtotal);
    $('previewDiscount').textContent = money(values.discount);
    $('previewTax').textContent = money(values.tax);
    $('previewTotal').innerHTML = money(values.total) + ' <small>ریال</small>';
  }

  function renderItems() {
    const body = $('invoiceItems');
    $('itemCount').textContent = money(state.items.length) + ' قلم';
    if (!state.items.length) {
      body.innerHTML = '<tr><td colspan="8" class="empty-row">هنوز کالایی اضافه نشده است.</td></tr>';
    } else {
      body.innerHTML = state.items.map((item, index) => '<tr>' +
        '<td>' + escapeHtml(item.product_code) + '</td><td title="' + escapeHtml(item.product_name) + '">' + escapeHtml(item.product_name) + '</td>' +
        '<td class="muted">نامشخص</td>' +
        '<td><input aria-label="تعداد" data-index="' + index + '" data-field="quantity" type="number" min="0.001" step="0.001" value="' + item.quantity + '"></td>' +
        '<td>' + escapeHtml(item.unit || '—') + '</td>' +
        '<td><input aria-label="قیمت واحد" data-index="' + index + '" data-field="unit_price" type="number" min="0" step="0.01" value="' + item.unit_price + '"></td>' +
        '<td>' + money(item.quantity * item.unit_price) + '</td>' +
        '<td><button class="danger" data-remove="' + index + '" type="button">حذف</button></td></tr>').join('');
    }
    totals();
    renderPreview();
  }

  function renderPreview() {
    const customerName = $('customerName').value.trim();
    const nationalId = $('customerNationalId').value.trim();
    const phone = $('customerPhone').value.trim();
    const address = $('customerAddress').value.trim();
    const note = $('notes').value.trim();
    const company = state.company || {};
    const companyName = company.company_name || 'نام شرکت شما';
    const jalaliDate = datePicker ? datePicker.getValue() : $('invoiceDate').value;
    $('previewDate').textContent = jalaliDate || '—';
    $('previewCustomerName').textContent = customerName || 'نام مشتری';
    $('previewCustomerNationalId').textContent = 'شناسه: ' + (nationalId || '—');
    $('previewCustomerPhone').textContent = 'تلفن: ' + (phone || '—');
    $('previewCustomerAddress').textContent = address || 'نشانی مشتری در این قسمت نمایش داده می‌شود.';
    $('previewCompanyName').textContent = companyName;
    $('previewFooterCompany').textContent = companyName;
    $('previewCompanyMeta').textContent = [company.national_id ? 'شناسه ملی ' + company.national_id : '', company.economic_code ? 'کد اقتصادی ' + company.economic_code : ''].filter(Boolean).join(' · ') || 'مشخصات فروشنده';
    $('previewFooterPhone').textContent = 'تلفن: ' + (company.phone || '—');
    $('previewNotes').textContent = note || '—';
    $('previewNotesWrap').hidden = !note;
    const logo = $('previewLogo');
    if (company.logo_path) logo.innerHTML = '<img src="' + escapeHtml(company.logo_path) + '" alt="لوگوی فروشنده">';
    else logo.textContent = 'PF';
    $('previewItems').innerHTML = state.items.length ? state.items.map((item, index) =>
      '<tr><td>' + money(index + 1) + '</td><td>' + escapeHtml(item.product_name) + '<br><small>' + escapeHtml(item.product_code) + '</small></td>' +
      '<td>' + money(item.quantity) + ' ' + escapeHtml(item.unit || '') + '</td><td>' + money(item.unit_price) + '</td><td>' + money(item.quantity * item.unit_price) + '</td></tr>'
    ).join('') : '<tr><td colspan="5" class="paper-empty">اقلام انتخاب‌شده در این قسمت نمایش داده می‌شوند.</td></tr>';
  }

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
    state.items.splice(Number(event.target.dataset.remove), 1);
    renderItems();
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
        $('searchResults').innerHTML = data.items.map(item => '<div class="result">' +
          '<div><strong>' + escapeHtml(item.ProductName) + '</strong><small>' + escapeHtml(item.ProductCode) + ' · آخرین قیمت: ' + money(item.UnitPrice) + ' · تاریخ: ' + escapeHtml(item.PriceDate || '—') + '</small></div>' +
          '<button type="button" data-add="' + escapeHtml(item.ProductCode) + '" data-name="' + escapeHtml(item.ProductName) + '" data-price="' + Number(item.UnitPrice) + '">افزودن به سند</button></div>'
        ).join('') || '<p class="muted">کالایی پیدا نشد.</p>';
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

  ['discountAmount','taxRate'].forEach(id => $(id).addEventListener('input', totals));
  ['customerName','customerNationalId','customerPhone','customerAddress','notes'].forEach(id => $(id).addEventListener('input', renderPreview));

  if (window.iZiDatePicker) {
    datePicker = new window.iZiDatePicker('#invoiceDate', {
      value: new Date(),
      calendar: 'jalali',
      locale: 'fa',
      inputDigits: 'latn',
      accent: '#0f8b83',
      size: 'md',
      theme: 'light',
      showPreview: true,
      showMonthYearSelector: true,
      yearPicker: 'grid',
      footerButtons: ['today', 'clear'],
      highlightToday: true,
      highlightWeekend: true,
      suppressKeyboard: 'auto',
      animation: 'fade'
    });
    $('invoiceDate').addEventListener('change', renderPreview);
  } else {
    $('invoiceDate').placeholder = 'تقویم بارگذاری نشد';
  }

  $('saveInvoice').addEventListener('click', async () => {
    if (!state.items.length) { message('ابتدا کالا اضافه کنید.', 'error'); return; }
    const invoiceDate = datePicker ? datePicker.getValue('iso') : '';
    if (!invoiceDate) { message('تاریخ شمسی پیش‌فاکتور را انتخاب کنید.', 'error'); return; }
    const payload = {
      invoice_date:invoiceDate, customer_name:$('customerName').value,
      customer_national_id:$('customerNationalId').value, customer_phone:$('customerPhone').value,
      customer_address:$('customerAddress').value, notes:$('notes').value,
      discount_amount:Number($('discountAmount').value || 0), tax_rate:Number($('taxRate').value || 0),
      items:state.items
    };
    try {
      const result = await request('/api/invoices', {method:'POST', body:JSON.stringify(payload)});
      message('پیش‌فاکتور با شماره داخلی ' + result.invoice_id + ' ثبت شد.', 'success');
    } catch (error) { message(error.message, 'error'); }
  });
  $('printInvoice').addEventListener('click', () => window.print());

  $('settingsButton').addEventListener('click', async () => {
    try {
      const data = await request('/api/settings');
      state.company = data.settings || {};
      const form = $('settingsForm');
      Object.entries(state.company).forEach(([key, value]) => {
        const fieldName = key.replace(/[A-Z]/g, c => '_' + c.toLowerCase());
        const field = form.elements[fieldName];
        if (field) field.value = value || '';
      });
      renderPreview();
      $('settingsDialog').showModal();
    } catch (error) { message(error.message, 'error'); }
  });
  $('saveSettings').addEventListener('click', async () => {
    const form = $('settingsForm');
    const data = Object.fromEntries(new FormData(form).entries());
    try {
      await request('/api/settings', {method:'POST', body:JSON.stringify(data)});
      state.company = data;
      $('settingsDialog').close();
      renderPreview();
      message('تنظیمات فروشنده ذخیره شد.', 'success');
    } catch (error) { message(error.message, 'error'); }
  });
  $('cancelSettings').addEventListener('click', () => $('settingsDialog').close());
  renderItems();
})();
