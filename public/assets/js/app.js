(() => {
  const $ = (id) => document.getElementById(id);
  const base = window.APP_BASE_PATH || '';
  const api = (path) => base + path;
  const state = { items: [], company: {}, previewDate: '', invoiceNumber: '', viewingSaved: false };
  const money = (value) => new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(Number(value || 0));
  const displayProductDate = (value) => {
    const date = String(value ?? '').trim();
    if (!date) return '—';
    if (/^\\d{4}-\\d{2}-\\d{2}$/.test(date)) {
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {year:'numeric', month:'2-digit', day:'2-digit'})
        .format(new Date(date + 'T12:00:00'));
    }
    return date;
  };
  const message = (text, type = '') => { $('message').textContent = text; $('message').className = type; };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let datePicker = null;
  let localProductDatePicker = null;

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
    const jalaliDate = state.previewDate || (datePicker ? datePicker.getValue() : $('invoiceDate').value);
    $('previewDate').textContent = jalaliDate || '—';
    $('previewCustomerName').textContent = customerName || 'نام مشتری';
    $('previewCustomerNationalId').textContent = 'شناسه: ' + (nationalId || '—');
    $('previewCustomerPhone').textContent = 'تلفن: ' + (phone || '—');
    $('previewCustomerAddress').textContent = address || 'نشانی مشتری در این قسمت نمایش داده می‌شود.';
    $('previewCompanyName').textContent = companyName;
    $('previewFooterCompany').textContent = companyName;
    $('previewCompanyMeta').textContent = [company.national_id ? 'شناسه ملی ' + company.national_id : '', company.economic_code ? 'کد اقتصادی ' + company.economic_code : '', company.registration_number ? 'شماره ثبت ' + company.registration_number : '', company.phone ? 'تلفن ' + company.phone : ''].filter(Boolean).join(' · ') || 'مشخصات فروشنده';
    $('previewCompanyAddress').textContent = company.address || '';
    $('previewFooterPhone').textContent = 'تلفن: ' + (company.phone || '—');
    $('previewInvoiceNumber').textContent = state.invoiceNumber || 'پیش‌نویس';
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
        const items = Array.isArray(data?.items) ? data.items : [];
        $('searchResults').innerHTML = items.map(item => '<div class="result">' +
          '<div><strong>' + escapeHtml(item.ProductName) + '</strong><small>' + escapeHtml(item.ProductCode) + ' · ' + (item.Source === 'local' ? 'ثبت‌شده در برنامه' : 'راهکاران') + ' · قیمت: ' + money(item.UnitPrice) + ' ریال · تاریخ: ' + escapeHtml(displayProductDate(item.PriceDate)) + '</small></div>' +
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
      if (state.viewingSaved) { message('این پیش‌فاکتور ذخیره‌شده فقط برای مشاهده است. برای ثبت سند جدید، فرم را بازنشانی کنید.', 'error'); return; }
      const result = await request('/api/invoices', {method:'POST', body:JSON.stringify(payload)});
      state.invoiceNumber = result.invoice_number || ('#' + result.invoice_id);
      $('previewInvoiceNumber').textContent = state.invoiceNumber;
      message('پیش‌فاکتور ' + state.invoiceNumber + ' ثبت شد.', 'success');
    } catch (error) { message(error.message, 'error'); }
  });
  $('printInvoice').addEventListener('click', () => window.print());

  let invoiceSearchTimer;
  $('invoiceSearch').addEventListener('input', () => {
    clearTimeout(invoiceSearchTimer);
    const term = $('invoiceSearch').value.trim();
    if (term.length < 1) {
      $('invoiceSearchResults').innerHTML = '';
      $('invoiceSearchStatus').textContent = '';
      return;
    }
    invoiceSearchTimer = setTimeout(async () => {
      $('invoiceSearchStatus').textContent = 'در حال جستجو...';
      try {
        const data = await request('/api/invoices?q=' + encodeURIComponent(term));
        $('invoiceSearchResults').innerHTML = data.items.length ? data.items.map(item =>
          '<div class="result"><div><strong>' + escapeHtml(item.InvoiceNumber || ('#' + item.InvoiceId)) + ' · ' + escapeHtml(item.CustomerName || 'بدون نام مشتری') + '</strong>' +
          '<small>تاریخ: ' + escapeHtml(item.InvoiceDate || '—') + ' · مبلغ: ' + money(item.TotalAmount) + ' ریال · تلفن: ' + escapeHtml(item.CustomerPhone || '—') + '</small></div>' +
          '<button type="button" data-open-invoice="' + Number(item.InvoiceId) + '">نمایش پیش‌فاکتور</button></div>'
        ).join('') : '<p class="muted">پیش‌فاکتوری پیدا نشد.</p>';
        $('invoiceSearchStatus').textContent = data.items.length >= 50 ? '۵۰ نتیجه اخیر' : data.items.length + ' نتیجه';
      } catch (error) {
        $('invoiceSearchStatus').textContent = error.message;
      }
    }, 300);
  });

  $('invoiceSearchResults').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-open-invoice]');
    if (!button) return;
    button.disabled = true;
    try {
      const data = await request('/api/invoices/' + Number(button.dataset.openInvoice));
      const invoice = data.invoice;
      const date = String(invoice.InvoiceDate || '').slice(0, 10);
      const currentCompany = await getCompanySettings();
      state.company = {
        ...currentCompany,
        company_name: invoice.SellerCompanyName || currentCompany.company_name || '',
        economic_code: invoice.SellerEconomicCode || currentCompany.economic_code || '',
        national_id: invoice.SellerNationalId || currentCompany.national_id || '',
        registration_number: invoice.SellerRegistrationNumber || currentCompany.registration_number || '',
        phone: invoice.SellerPhone || currentCompany.phone || '',
        address: invoice.SellerAddress || currentCompany.address || '',
        logo_path: invoice.SellerLogoPath || currentCompany.logo_path || ''
      };
      state.items = (invoice.items || []).map(item => ({
        product_code: item.ProductCode,
        product_name: item.ProductName,
        unit: item.Unit || '',
        quantity: Number(item.Quantity),
        unit_price: Number(item.UnitPrice)
      }));
      $('customerName').value = invoice.CustomerName || '';
      $('customerNationalId').value = invoice.CustomerNationalId || '';
      $('customerPhone').value = invoice.CustomerPhone || '';
      $('customerAddress').value = invoice.CustomerAddress || '';
      $('notes').value = invoice.Notes || '';
      $('discountAmount').value = Number(invoice.DiscountAmount || 0);
      $('taxRate').value = Number(invoice.TaxRate || 0);
      state.previewDate = date ? new Intl.DateTimeFormat('fa-IR-u-ca-persian', {year:'numeric', month:'2-digit', day:'2-digit'}).format(new Date(date + 'T12:00:00')) : '';
      state.invoiceNumber = invoice.InvoiceNumber || ('#' + invoice.InvoiceId);
      state.viewingSaved = true;
      $('saveInvoice').disabled = true;
      $('saveInvoice').title = 'پیش‌فاکتور ذخیره‌شده فقط قابل مشاهده است';
      $('previewDate').textContent = state.previewDate || '—';
      renderItems();
      message('پیش‌فاکتور ' + state.invoiceNumber + ' بارگذاری شد.', 'success');
      $('invoicePreview').scrollIntoView({behavior:'smooth', block:'start'});
    } catch (error) {
      message(error.message, 'error');
    } finally {
      button.disabled = false;
    }
  });


  $('newInvoice').addEventListener('click', () => window.location.reload());

  const localProductDialog = $('localProductDialog');
  const localProductForm = $('localProductForm');
  localProductDialog.addEventListener('close', () => {
    if (localProductDatePicker) {
      localProductDatePicker.destroy();
      localProductDatePicker = null;
    }
  });
  $('localProductButton').addEventListener('click', () => {
    $('localProductMessage').textContent = '';
    localProductForm.reset();
    localProductForm.elements.product_code.readOnly = false;
    localProductForm.elements.product_name.readOnly = false;
    $('localProductSearch').value = '';
    $('localProductSearchResults').innerHTML = '';
    localProductDialog.showModal();

    // Initialize after the dialog is visible so the calendar can calculate
    // its position and dimensions correctly.
    if (!localProductDatePicker && window.iZiDatePicker) {
      localProductDatePicker = new window.iZiDatePicker('#localProductRegistrationDate', {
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
        animation: 'fade',
        appendTo: '#localProductDialog'
      });
    }
  });
  $('cancelLocalProduct').addEventListener('click', () => localProductDialog.close());
  $('closeLocalProduct').addEventListener('click', () => localProductDialog.close());

  let localProductSearchTimer;
  $('localProductSearch').addEventListener('input', () => {
    clearTimeout(localProductSearchTimer);
    const term = $('localProductSearch').value.trim();
    if (term.length < 1) {
      $('localProductSearchResults').innerHTML = '';
      return;
    }
    localProductSearchTimer = setTimeout(async () => {
      try {
        const data = await request('/api/local-products?q=' + encodeURIComponent(term));
        const items = Array.isArray(data?.items) ? data.items : [];
        $('localProductSearchResults').innerHTML = items.length ? items.map(item =>
          '<div class="result"><div><strong>' + escapeHtml(item.ProductName) + '</strong>' +
          '<small>' + escapeHtml(item.ProductCode) + ' · آخرین قیمت: ' + money(item.UnitPrice) + ' ریال · تاریخ: ' + escapeHtml(displayProductDate(item.PriceDate)) + '</small></div>' +
          '<button type="button" data-select-local="' + escapeHtml(item.ProductCode) + '" data-name="' + escapeHtml(item.ProductName) + '" data-price="' + Number(item.UnitPrice) + '">ویرایش قیمت</button></div>'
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
    $('localProductMessage').className = '';
    $('localProductSearchResults').innerHTML = '';
  });

  $('saveLocalProduct').addEventListener('click', async () => {
    if (!localProductForm.reportValidity()) return;
    const data = Object.fromEntries(new FormData(localProductForm).entries());
    data.registration_date = localProductDatePicker ? localProductDatePicker.getValue('iso') : '';
    if (!data.registration_date) { $('localProductMessage').textContent = 'تاریخ شمسی را انتخاب کنید.'; $('localProductMessage').className = 'error'; return; }
    data.unit_price = Number(data.unit_price);
    try {
      await request('/api/local-products', {method:'POST', body:JSON.stringify(data)});
      localProductForm.elements.product_code.value = '';
      localProductForm.elements.product_name.value = '';
      localProductForm.elements.unit_price.value = '';
      localProductForm.elements.product_code.readOnly = false;
      localProductForm.elements.product_name.readOnly = false;
      $('localProductSearch').value = '';
      $('localProductSearchResults').innerHTML = '';
      localProductDialog.close();
      $('productSearch').value = data.product_code;
      $('productSearch').dispatchEvent(new Event('input'));
      message('قیمت کالا با موفقیت ثبت شد؛ سوابق قیمت قبلی حفظ شده است.', 'success');
    } catch (error) {
      $('localProductMessage').textContent = error.message;
      $('localProductMessage').className = 'error';
    }
  });


  async function getCompanySettings() {
    const data = await request('/api/settings');
    return data.settings || {};
  }

  async function loadCompanySettings() {
    state.company = await getCompanySettings();
    renderPreview();
    return state.company;
  }

  $('settingsButton').addEventListener('click', async () => {
    const dialog = $('settingsDialog');
    const form = $('settingsForm');
    const status = $('settingsMessage');
    if (!dialog.open) dialog.showModal();
    status.textContent = 'در حال دریافت مشخصات فروشنده...';
    status.className = '';
    try {
      const settings = await loadCompanySettings();
      Object.entries(settings).forEach(([key, value]) => {
        const field = form.elements[key];
        if (field) field.value = value ?? '';
      });
      status.textContent = Object.values(settings).some(value => String(value ?? '').trim() !== '')
        ? 'مشخصات فروشنده بارگذاری شد.'
        : 'هنوز مشخصات فروشنده ثبت نشده است؛ اطلاعات را وارد و ذخیره کنید.';
      status.className = 'success';
    } catch (error) {
      status.textContent = 'دریافت اطلاعات از پایگاه داده ناموفق بود: ' + error.message;
      status.className = 'error';
      message('بارگذاری تنظیمات فروشنده ناموفق بود: ' + error.message, 'error');
    }
  });
  $('saveSettings').addEventListener('click', async () => {
    const form = $('settingsForm');
    const data = Object.fromEntries(new FormData(form).entries());
    try {
      await request('/api/settings', {method:'POST', body:JSON.stringify(data)});
      state.company = data;
      renderPreview();
      $('settingsDialog').close();
      message('تنظیمات فروشنده ذخیره شد و در پیش‌نمایش اعمال شد.', 'success');
    } catch (error) {
      message('ذخیره تنظیمات فروشنده ناموفق بود: ' + error.message, 'error');
    }
  });
  $('closeSettings').addEventListener('click', () => $('settingsDialog').close());
  $('cancelSettings').addEventListener('click', () => $('settingsDialog').close());
  renderItems();
  loadCompanySettings().catch(error => message('بارگذاری مشخصات فروشنده ناموفق بود: ' + error.message, 'error'));
})();
