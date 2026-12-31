(() => {
    function report(element, message, error = false) {
        element.textContent = message;
        element.classList.toggle('text-danger', error);
    }

    async function send(route, data) {
        const response = await fetch(route, {method: 'POST', body: data});
        const json = await response.json().catch(() => null);
        if (!response.ok || !json) {
            throw new Error(json?.error || 'Chưa xử lý được yêu cầu. Tải lại trang hoặc thử lại.');
        }
        return json;
    }

    function bindExcel(panel, token, showRows) {
        const file = panel.querySelector('[data-food-file]');
        const read = panel.querySelector('[data-food-read]');
        const status = panel.querySelector('[data-food-status]');
        read.addEventListener('click', async () => {
            if (!file.files.length) {
                report(status, 'Chọn tệp .xlsx để tiếp tục.', true);
                file.focus();
                return;
            }
            const data = new FormData();
            data.set('action', 'food_excel_preview');
            data.set('type', panel.dataset.type);
            data.set('food_token', token.value);
            data.set('food_file', file.files[0]);
            read.disabled = true;
            file.disabled = true;
            report(status, 'Đang đọc tệp…');
            try {
                const result = await send(panel.dataset.route, data);
                showRows(result.rows);
                file.value = '';
                report(status, `Đã nạp ${result.rows.length} dòng. Kiểm tra bảng trước khi lưu.`);
            } catch (error) {
                report(status, error.message, true);
            } finally {
                read.disabled = false;
                file.disabled = false;
            }
        });
    }

    const supplierPanel = document.getElementById('ntSupplierExcel');
    if (supplierPanel) {
        const preview = supplierPanel.querySelector('[data-food-suppliers-preview]');
        const body = preview.querySelector('tbody');
        const status = supplierPanel.querySelector('[data-food-status]');
        const save = preview.querySelector('button[type="submit"]');
        const columns = {name: ['Tên nhà cung cấp', 191], address: ['Địa chỉ', 255],
            phone: ['Điện thoại', 50], tax_code: ['Mã số thuế', 32]};
        bindExcel(supplierPanel, preview.elements.food_token, rows => {
            if (body.rows.length) throw new Error('Lưu hoặc xóa các dòng đang xem trước khi đọc tệp khác.');
            rows.forEach((values, index) => {
                const row = body.insertRow();
                for (const [field, [label, length]] of Object.entries(columns)) {
                    const input = document.createElement('input');
                    input.name = `suppliers[${index}][${field}]`;
                    input.value = values[field];
                    input.maxLength = length;
                    input.required = field === 'name';
                    input.className = 'form-control form-control-sm';
                    input.setAttribute('aria-label', label);
                    row.insertCell().append(input);
                }
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = 'Xóa dòng';
                remove.className = 'btn btn-outline-secondary btn-sm text-nowrap';
                row.insertCell().append(remove);
            });
            preview.hidden = false;
        });
        body.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button || save.disabled) return;
            button.closest('tr').remove();
            report(status, body.rows.length ? `Còn ${body.rows.length} dòng chờ lưu.` : 'Đã bỏ các dòng xem trước.');
            preview.hidden = !body.rows.length;
        });
        preview.addEventListener('submit', async event => {
            event.preventDefault();
            if (save.disabled) return;
            const data = new FormData(preview);
            data.set('action', 'food_supplier_import');
            save.disabled = true;
            report(status, 'Đang lưu…');
            try {
                await send(supplierPanel.dataset.route, data);
                window.location.reload();
            } catch (error) {
                report(status, error.message, true);
                save.disabled = false;
            }
        });
    }

    const form = document.getElementById('ntFoodForm');
    if (!form) return;
    const kind = document.getElementById('ntFoodKind');
    const party = document.getElementById('ntFoodParty');
    const items = document.getElementById('ntFoodItems');
    const itemTemplate = document.getElementById('ntFoodItemTemplate');
    const paste = document.getElementById('ntFoodPaste');
    const pasteStatus = document.getElementById('ntFoodPasteStatus');
    const source = document.getElementById('ntFoodSource');
    const loadSource = document.getElementById('ntFoodLoadSource');
    const extra = document.getElementById('ntFoodExtra');
    const formatter = new Intl.NumberFormat('vi-VN');
    const excel = document.getElementById('ntFoodExcel');
    const bulkStatus = document.getElementById('ntFoodBulkStatus');
    const pickAll = document.getElementById('ntFoodPickAll');
    const basicFields = ['item', 'unit', 'quantity', 'price'];
    let nextIndex = items.rows.length;
    let showExtra = false;

    function update() {
        const purchase = kind.value === 'purchase';
        const warehouse = ['receipt', 'issue'].includes(kind.value);
        const sourceKind = {receipt: 'purchase', issue: 'receipt', support_use: 'support_in'}[kind.value];
        const visible = {purchase, warehouse, stock: purchase || warehouse, support: !purchase && !warehouse,
            issue: kind.value === 'issue', linked: Boolean(sourceKind)};
        form.querySelectorAll('[data-food-group]').forEach(field => {
            const enabled = Boolean(visible[field.dataset.foodGroup]);
            field.hidden = !enabled || (field.hasAttribute('data-food-extra') && !showExtra);
            field.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = !enabled; });
        });
        for (const option of source.options) {
            if (!option.value) continue;
            option.disabled = option.dataset.sourceKind !== sourceKind;
            option.hidden = option.disabled;
        }
        if (source.selectedOptions[0]?.disabled) source.value = '';
        source.required = kind.value === 'support_use';
        loadSource.disabled = !source.value;
        party.required = !purchase;
        document.getElementById('ntFoodSave').disabled = form.dataset.ledgerReady !== '1'
            || ((purchase || warehouse) && form.dataset.inputReady !== '1');
        document.getElementById('ntFoodPartyLabel').textContent = {
            purchase: 'Nơi mua chung (nếu có)', receipt: 'Người giao hàng', issue: 'Người nhận hàng'
        }[kind.value] || 'Đơn vị hoặc người hỗ trợ';
        document.getElementById('ntFoodReferenceLabel').textContent = visible.issue ? 'Yêu cầu' : 'Theo chứng từ';
        document.getElementById('ntFoodQuantityLabel').textContent = visible.issue ? 'Thực xuất' : warehouse ? 'Thực nhập' : 'Số lượng';
        total();
    }

    function inputFor(row, field) {
        return row.querySelector(`input[name$="[${field}]"]`);
    }

    function quantityMilli(value) {
        const parts = /^([0-9]{1,7})(?:[.,]([0-9]{1,3}))?$/.exec(value.trim());
        return parts ? BigInt(parts[1]) * 1000n + BigInt((parts[2] || '').padEnd(3, '0')) : 0n;
    }

    function wholePrice(value) {
        const raw = value.trim();
        const price = /^\d{1,3}(?:\.\d{3})+$/.test(raw) ? raw.replaceAll('.', '') : raw;
        return /^[0-9]{1,9}$/.test(price) ? BigInt(price) : null;
    }

    function populatedRows() {
        return Array.from(items.rows).filter(row => basicFields.some(field => inputFor(row, field).value.trim()));
    }

    function pickedRows() {
        return populatedRows().filter(row => row.querySelector('[data-food-pick]').checked);
    }

    function selection() {
        const available = populatedRows();
        for (const row of items.rows) {
            const checkbox = row.querySelector('[data-food-pick]');
            checkbox.disabled = !available.includes(row);
            if (checkbox.disabled) checkbox.checked = false;
        }
        const count = pickedRows().length;
        pickAll.checked = count > 0 && count === available.length;
        pickAll.indeterminate = count > 0 && count < available.length;
        pickAll.disabled = !available.length;
        document.getElementById('ntFoodPickCount').textContent = count ? `· Đã chọn ${count} dòng` : '';
    }

    function total() {
        let grand = 0n;
        for (const row of items.rows) {
            const quantity = quantityMilli(inputFor(row, 'quantity').value);
            const price = wholePrice(inputFor(row, 'price').value);
            const amount = price === null ? 0n : (quantity * price + 500n) / 1000n;
            row.querySelector('[data-food-total]').textContent = formatter.format(amount);
            grand += amount;
        }
        document.getElementById('ntFoodGrandTotal').textContent = formatter.format(grand) + ' đ';
        selection();
    }

    function validValue(field, value) {
        return field === 'quantity' ? quantityMilli(value) > 0n : wholePrice(value) !== null;
    }

    function appendRows(rows) {
        const blank = Array.from(items.rows).filter(row => Array.from(row.querySelectorAll('input[name],select')).every(field => !field.value));
        if (items.rows.length - blank.length + rows.length > 100) {
            throw new Error('Một chứng từ có tối đa 100 dòng.');
        }
        blank.forEach(row => row.remove());
        rows.forEach(appendLine);
        update();
    }

    function appendLine(values = []) {
        const fragment = itemTemplate.content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach(input => {
            input.name = input.name.replace('__INDEX__', nextIndex);
        });
        const row = fragment.firstElementChild;
        basicFields.forEach((field, i) => { inputFor(row, field).value = values[i] || ''; });
        items.append(fragment);
        nextIndex += 1;
        return row;
    }

    kind.addEventListener('change', update);
    source.addEventListener('change', () => { loadSource.disabled = !source.value; });
    loadSource.addEventListener('click', () => {
        const url = new URL(form.dataset.copyRoute, window.location.href);
        url.searchParams.set('copy_doc', source.value);
        if (kind.value === 'issue') {
            const date = document.getElementById('ntFoodDate').value;
            const meal = document.getElementById('ntFoodMeal').value;
            if (date && meal) {
                url.searchParams.set('issue_date', date);
                url.searchParams.set('issue_meal', meal);
            }
        }
        url.hash = 'ntFoodEntry';
        window.location.assign(url);
    });
    extra.addEventListener('click', () => {
        showExtra = !showExtra;
        extra.setAttribute('aria-pressed', String(showExtra));
        extra.textContent = showExtra ? 'Ẩn cột in bổ sung' : 'Hiện cột in bổ sung';
        update();
    });
    items.addEventListener('input', total);
    pickAll.addEventListener('change', () => {
        const checked = pickAll.checked;
        populatedRows().forEach(row => { row.querySelector('[data-food-pick]').checked = checked; });
        selection();
    });
    document.getElementById('ntFoodBulkApply').addEventListener('click', () => {
        const rows = pickedRows();
        const values = {quantity: document.getElementById('ntFoodBulkQty').value.trim(),
            price: document.getElementById('ntFoodBulkPrice').value.trim()};
        const fields = Object.keys(values).filter(field => values[field] !== '');
        if (!rows.length || !fields.length) {
            report(bulkStatus, 'Chọn dòng và nhập số lượng hoặc đơn giá mới.', true);
            return;
        }
        if (!fields.every(field => validValue(field, values[field]))) {
            report(bulkStatus, 'Số lượng phải dương, tối đa 3 số lẻ. Đơn giá phải là số nguyên đồng không âm.', true);
            return;
        }
        for (const row of rows) for (const field of fields) inputFor(row, field).value = values[field];
        update();
        report(bulkStatus, `Đã cập nhật ${rows.length} dòng trong chứng từ đang nhập.`);
    });
    items.addEventListener('paste', event => {
        const field = ['quantity', 'price'].find(key => event.target.name?.endsWith(`[${key}]`));
        const values = event.clipboardData?.getData('text/plain').trim().split(/\r\n|\r|\n/).map(value => value.trim());
        if (!field || !values || values.length < 2) return;
        event.preventDefault();
        const status = document.getElementById('ntFoodBulk');
        status.open = true;
        const start = event.target.closest('tr').sectionRowIndex;
        const rows = Array.from(items.rows).slice(start, start + values.length);
        if (rows.length !== values.length || rows.some(row => !inputFor(row, 'item').value.trim())
            || !values.every(value => validValue(field, value))) {
            report(bulkStatus, 'Dán một cột giá trị hợp lệ, bắt đầu từ dòng có tên hàng. Số ô dán phải vừa các dòng hiện có.', true);
            return;
        }
        rows.forEach((row, index) => { inputFor(row, field).value = values[index]; });
        update();
        report(bulkStatus, `Đã dán giá trị vào ${rows.length} dòng.`);
    });
    bindExcel(excel, form.elements.food_token, rows => appendRows(rows.map(row => basicFields.map(field => row[field]))));
    form.addEventListener('submit', event => {
        if (excel.hidden || excel.parentElement.hidden) return;
        for (const row of populatedRows()) {
            const field = basicFields.find(key => {
                const value = inputFor(row, key).value.trim();
                return ['item', 'unit'].includes(key) ? !value : !validValue(key, value);
            });
            if (!field) continue;
            event.preventDefault();
            report(pasteStatus, `Kiểm tra ${inputFor(row, field).getAttribute('aria-label').toLowerCase()} ở dòng ${row.sectionRowIndex + 1}.`, true);
            inputFor(row, field).focus();
            return;
        }
    });
    items.addEventListener('click', event => {
        const remove = event.target.closest('[data-food-remove]');
        if (!remove) return;
        remove.closest('[data-food-item]').remove();
        if (!items.rows.length) appendLine();
        update();
    });
    document.getElementById('ntFoodAddLine').addEventListener('click', () => {
        if (items.rows.length >= 100) return;
        const row = appendLine();
        update();
        inputFor(row, 'item').focus();
    });
    document.getElementById('ntFoodPasteApply').addEventListener('click', () => {
        const rows = paste.value.split(/\r\n|\r|\n/).filter(line => line.trim())
            .map((line) => line.split(line.includes('\t') ? '\t' : ';').map(value => value.trim()));
        const first = rows[0]?.[0]?.toLocaleLowerCase('vi-VN');
        if (first && /^(tên hàng|tên mặt hàng|tên hàng hóa|mặt hàng)([,\s(]|$)/u.test(first)
            && /^(đơn vị|đvt)/iu.test(rows[0][1] || '')) rows.shift();
        const invalid = rows.findIndex(row => row.length !== 4 || row.some(value => !value)
            || row[0].length > 160 || row[1].length > 32 || !validValue('quantity', row[2]) || !validValue('price', row[3]));
        if (!rows.length || invalid !== -1) {
            report(pasteStatus, !rows.length ? 'Chưa có dữ liệu hàng hóa.'
                : `Dòng ${invalid + 1} cần đủ tên hàng, đơn vị, số lượng dương và đơn giá nguyên đồng.`, true);
            return;
        }
        try {
            appendRows(rows);
            paste.value = '';
            report(pasteStatus, `Đã thêm ${rows.length} dòng. Kiểm tra bảng trước khi lưu.`);
        } catch (error) {
            report(pasteStatus, error.message, true);
        }
    });
    update();
})();
