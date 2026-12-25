/**
 * Discount Manager admin page.
 *
 * Add-ons add discount types with window.wiseDiscountTypes[type] = {
 *   toggle(form):        show, hide and label the type's fields when the form changes
 *   validate(form, errors): push error messages for the type's fields
 *   fill(form, key, value): set a saved array setting of the type on an edited rule; return true when handled
 *   ownNotice: true      the type shows its own product page content (hides the "Default Notice" option)
 *   wisecartNote(form):  return true when the "wiseCart line" option applies to the type
 * }
 * and can use window.wiseDiscountAdmin = { apiRequest, toggle(form) }.
 */
window.wiseDiscountTypes = window.wiseDiscountTypes || {};

jQuery(document).ready(function ($) {
    const mainContainer = $('#wise-discount-manager-page');
    const types = window.wiseDiscountTypes;
    const restUrl = wiseDiscountManager.rest_url;
    const nonce = wiseDiscountManager.nonce;
    const currencySymbol = wiseDiscountManager.currency_symbol;

    /**
     * Helper function for making API requests.
     */
    function apiRequest(endpoint, method, data = null) {
        return $.ajax({
            url: restUrl + endpoint,
            method: method,
            beforeSend: xhr => xhr.setRequestHeader('X-WP-Nonce', nonce),
            contentType: 'application/json',
            data: data ? JSON.stringify(data) : null
        });
    }

    /**
     * Reloads the current page.
     */
    function reloadPage() {
        location.reload();
    }

    /**
     * Initializes Select2 for enhanced select fields and rich text editors.
     * @param {jQuery} context - The context in which to initialize the selects.
     */
    function initEnhancedSelects(context) {

        $(context).find('.wise-select2').each(function () {
            if ($(this).hasClass("select2-hidden-accessible")) {
                $(this).select2('destroy');
            }
            $(this).select2({ width: '100%' });
        });


        $(context).find('.wise-product-search').each(function () {
            if ($(this).hasClass("select2-hidden-accessible")) {
                $(this).select2('destroy');
            }
            $(this).select2({
                ajax: {
                    url: wiseDiscountManager.ajax_url,
                    dataType: 'json',
                    delay: 250,
                    data: params => ({
                        term: params.term,
                        action: 'wise_campaign_search_products',
                        security: wiseDiscountManager.search_products_nonce
                    }),
                    processResults: data => ({
                        results: data.results
                    }),
                    cache: true
                },
                minimumInputLength: 3,
                width: '100%',
                placeholder: $(this).data('placeholder')
            });
        });

        // Initialize rich text editor for page content
        initRichTextEditor(context);
        
        // Initialize color picker
        initColorPicker(context);
    }

    /**
     * Initializes color picker for color fields.
     * @param {jQuery} context - The context in which to initialize the color picker.
     */
    function initColorPicker(context) {
        $(context).find('.wise-color-picker').each(function() {
            const $input = $(this);
            if ($input.hasClass('wp-color-picker')) {
                // Already initialized
                return;
            }
            
            if (typeof $.fn.wpColorPicker !== 'undefined') {
                $input.wpColorPicker();
            } else {
                // Fallback to basic color input
                $input.attr('type', 'color');
            }
        });
    }

    /**
     * Initializes rich text editor for page content fields.
     * @param {jQuery} context - The context in which to initialize the editor.
     */
    function initRichTextEditor(context) {
        $(context).find('.wise-rich-editor').each(function() {
            const $textarea = $(this);
            const editorId = $textarea.attr('id') || 'wise-editor-' + Math.random().toString(36).substr(2, 9);
            $textarea.attr('id', editorId);

            // Initialize WordPress TinyMCE if available
            if (typeof wp !== 'undefined' && wp.editor && wp.editor.initialize) {
                wp.editor.initialize(editorId, {
                    tinymce: {
                        wpautop: true,
                        plugins: 'charmap colorpicker hr lists paste tabfocus textcolor fullscreen wordpress wpautoresize wpeditimage wpemoji wpgallery wplink wptextpattern',
                        toolbar1: 'bold italic underline strikethrough | bullist numlist | blockquote hr | alignleft aligncenter alignright | link unlink | wp_more | spellchecker fullscreen',
                        toolbar2: 'formatselect | forecolor backcolor | pastetext removeformat | charmap | outdent indent | undo redo | wp_help',
                        resize: 'vertical',
                        menubar: false,
                        branding: false,
                        relative_urls: false,
                        remove_script_host: false,
                        convert_urls: false,
                        browser_spellcheck: true,
                        fix_list_elements: true,
                        entities: '38,amp,60,lt,62,gt',
                        entity_encoding: 'raw',
                        keep_styles: false,
                        paste_webkit_styles: 'font-weight font-style color',
                        paste_remove_styles_if_webkit: true,
                        paste_strip_class_attributes: 'all',
                        paste_text_use_dialog: true,
                        wpeditimage_html5_captions: true,
                        setup: function(editor) {
                            editor.on('change', function() {
                                editor.save();
                            });
                        }
                    },
                    quicktags: {
                        buttons: 'strong,em,link,block,del,ins,img,ul,ol,li,code,more,close'
                    }
                });
            } else {
                // Fallback: Add HTML editing buttons if TinyMCE is not available
                addHtmlEditingButtons($textarea);
            }
        });
    }

    /**
     * Adds basic HTML editing buttons as fallback when TinyMCE is not available.
     * @param {jQuery} $textarea - The textarea element.
     */
    function addHtmlEditingButtons($textarea) {
        const buttonContainer = $('<div class="wise-html-buttons" style="margin-bottom: 10px;"></div>');
        const buttons = [
            { tag: 'strong', label: 'Bold', title: 'Bold text' },
            { tag: 'em', label: 'Italic', title: 'Italic text' },
            { tag: 'u', label: 'Underline', title: 'Underline text' },
            { tag: 'br', label: 'BR', title: 'Line break', single: true },
            { tag: 'p', label: 'P', title: 'Paragraph' },
            { tag: 'div', label: 'DIV', title: 'Division' },
            { tag: 'span', label: 'SPAN', title: 'Span', attributes: 'style=""' },
            { tag: 'img', label: 'IMG', title: 'Image', single: true, attributes: 'src="" alt=""' },
            { tag: 'a', label: 'Link', title: 'Link', attributes: 'href=""' }
        ];

        buttons.forEach(btn => {
            const button = $(`<button type="button" class="button button-small" title="${btn.title}">${btn.label}</button>`);
            button.on('click', function(e) {
                e.preventDefault();
                insertHtmlTag($textarea[0], btn.tag, btn.single, btn.attributes);
            });
            buttonContainer.append(button);
        });

        $textarea.before(buttonContainer);
    }

    /**
     * Inserts HTML tags into textarea at cursor position.
     * @param {HTMLElement} textarea - The textarea element.
     * @param {string} tag - The HTML tag to insert.
     * @param {boolean} single - Whether it's a self-closing tag.
     * @param {string} attributes - Additional attributes for the tag.
     */
    function insertHtmlTag(textarea, tag, single = false, attributes = '') {
        const start = textarea.selectionStart;
        const end = textarea.selectionEnd;
        const selectedText = textarea.value.substring(start, end);
        
        let insertion;
        if (single) {
            insertion = `<${tag}${attributes ? ' ' + attributes : ''} />`;
        } else {
            const attrs = attributes ? ' ' + attributes : '';
            insertion = `<${tag}${attrs}>${selectedText}</${tag}>`;
        }
        
        textarea.value = textarea.value.substring(0, start) + insertion + textarea.value.substring(end);
        
        // Set cursor position
        const newPos = single ? start + insertion.length : start + insertion.length - selectedText.length - tag.length - 3;
        textarea.setSelectionRange(newPos, newPos);
        textarea.focus();
    }

    // --- Modal Logic ---
    let selectedType = '';
    const showModal = () => $('#wise-discount-modal-backdrop, #wise-discount-modal-wrap').fadeIn(200);
    const hideModal = () => {
        $('#wise-discount-modal-backdrop, #wise-discount-modal-wrap').fadeOut(200, () => {
            $('.template-item').removeClass('selected');
            $('#template-examples').html('<p>Select a discount type to see examples.</p>');
            $('#create-discount-rule').prop('disabled', true);
            selectedType = '';
        });
    };

    $(document).on('click', '#wise-add-new-discount', function (e) {
        e.preventDefault();
        // With one discount type there is nothing to pick: open its form right away
        const typeIds = Object.keys(wiseDiscountManager.types || {});
        if (typeIds.length === 1) {
            addNewDiscountForm(typeIds[0]);
            return;
        }
        showModal();
    });
    $(document).on('click', '#wise-discount-modal-wrap .wise-modal-close', hideModal);
    $(document).on('click', '#wise-discount-modal-backdrop', hideModal);

    $(document).on('click', '.template-item', function () {
        $('.template-item').removeClass('selected');
        $(this).addClass('selected');
        selectedType = $(this).data('type');
        const type = (wiseDiscountManager.types || {})[selectedType];
        if (type && type.example) {
            $('#template-examples').html(type.example);
        }
        $('#create-discount-rule').prop('disabled', false);
    });

    $(document).on('click', '#create-discount-rule', function () {
        if (selectedType) {
            addNewDiscountForm(selectedType);
            hideModal();
        }
    });

    // --- Form Logic ---
    function addNewDiscountForm(type) {
        const formHtml = $('#wise-discount-form-template').html();
        const newForm = $(formHtml);
        newForm.find('.discount-type-selector').val(type);
        $('#wise-new-form-container').empty().append(newForm).hide().slideDown(300);
        toggleDiscountFields(newForm);
        initEnhancedSelects(newForm);
    }

    function toggleDiscountFields(form) {
        const selectedType = form.find('.discount-type-selector').val();
        form.find('.discount-type-fields').hide();
        form.find('.discount-type-fields input, .discount-type-fields select, .discount-type-fields textarea').prop('disabled', true);

        const activeFields = form.find('.' + selectedType + '-fields');
        activeFields.show();
        activeFields.find('input, select, textarea').prop('disabled', false);


        // Toggle child fields based on parent radio/checkbox state
        form.find('[data-parent]').each(function () {
            const $child = $(this);
            const parentName = $child.data('parent');
            const parentValue = $child.data('value').toString();
            const $parent = form.find(`[name="${parentName}"]`);
            let shouldShow = false;

            if ($parent.is(':checkbox')) {
                shouldShow = $parent.is(':checked') && parentValue === '1';
            } else if ($parent.is(':radio')) {
                shouldShow = form.find(`[name="${parentName}"]:checked`).val() === parentValue;
            }

            $child.toggle(shouldShow);

            if (!shouldShow) {
                $child.find('input, select, textarea').val('');
                if ($child.find('input[type="checkbox"]').length) {
                    $child.find('input[type="checkbox"]').prop('checked', false);
                }
            }
        });

        // Percentage or currency after the amount
        const simpleDiscountMode = form.find('input[name="rules[simple][discount_mode]"]:checked').val();
        form.find('.simple-fields .wise-amount-indicator').text(simpleDiscountMode === 'percentage' ? '%' : currencySymbol);

        // Fields of the other discount types
        Object.keys(types).forEach(id => {
            if (types[id] && typeof types[id].toggle === 'function') {
                types[id].toggle(form, selectedType);
            }
        });

        // Show/hide cart notice and sale badge text fields
        const cartNoticeEnabled = form.find('input[name="rules[common][cart_notice]"]').is(':checked');
        const saleBadgeEnabled = form.find('input[name="rules[common][sale_badge]"]').is(':checked');
        
        form.find('.wise-cart-notice-text').toggle(cartNoticeEnabled);
        form.find('.wise-sale-badge-text').toggle(saleBadgeEnabled);

        // The wiseCart line is for rules that wait for a cart amount: they are steps on its progress bar
        const type = types[selectedType] || {};
        const minOrder = parseFloat(form.find('[name="rules[common][min_order_value]"]').val()) || 0;
        form.find('.wise-wisecart-note-row').toggle(minOrder > 0 || (typeof type.wisecartNote === 'function' && !!type.wisecartNote(form)));

        // Types with their own product page content have no default notice to hide
        const defaultNoticeRow = form.find('.wise-default-notice-row');
        if (type.ownNotice) {
            defaultNoticeRow.hide();
            form.find('input[name="rules[common][override_default_notice]"]').prop('checked', true);
        } else {
            defaultNoticeRow.show();
        }
    }

    // --- Event Delegation for All Actions ---
    mainContainer.on('change', '.discount-type-selector, input[type="radio"], input[type="checkbox"], input[name$="[min_order_value]"]', function () {
        toggleDiscountFields($(this).closest('.wise-discount-form-wrap, .wise-discount-form'));
    });

    mainContainer.on('click', '.close-discount-form', function () {
        if (confirm('Are you sure you want to close without saving? Any unsaved changes will be lost.')) {
            const formWrap = $(this).closest('.wise-discount-form-wrap');
            const editRow = $(this).closest('.wise-edit-form-row');

            if (editRow.length) {
                const id = editRow.attr('id').replace('edit-discount-', '');
                mainContainer.find(`.wise-edit-discount[data-id="${id}"]`).text('Edit');
                editRow.slideUp(200, () => editRow.find('td').empty());
            } else {
                formWrap.slideUp(300, () => formWrap.remove());
            }
        }
    });
    mainContainer.on('click', '.handlediv', function () { $(this).closest('.postbox').toggleClass('closed'); });


    mainContainer.on('click', '.save-discount-rule', function (e) {
        e.preventDefault();
        const $button = $(this);
        const $form = $button.closest('form.wise-discount-form');
        
        // Validate form before submitting
        if (!validateDiscountForm($form)) {
            return false;
        }
        
        const formData = $form.serializeArray();
        let data = { rules: {} };


        const setProperty = (obj, path, value) => {
            let current = obj;
            for (let i = 0; i < path.length - 1; i++) {
                const key = path[i];
                if (!current[key] || typeof current[key] !== 'object') {
                    const nextKey = path[i + 1];
                    current[key] = (nextKey === '' || nextKey.match(/^\d+$/)) ? [] : {};
                }
                current = current[key];
            }
            const lastKey = path[path.length - 1];

            if (lastKey === '') {
               if (Array.isArray(current)) {
                    current.push(value);
                }
            } else if (Array.isArray(current[lastKey])) {
                current[lastKey].push(value);
            } else {
                if (typeof current[lastKey] !== 'undefined') {
                }
                current[lastKey] = value;
            }
        };


        formData.forEach(item => {
            const name = item.name;
            const value = item.value;
            if (name.startsWith('rules[')) {
                const path = name.replace(/\]/g, '').replace(/\[/g, '.').split('.').slice(1);
                setProperty(data.rules, path, value);
            } else {
                data[name] = value;
            }
        });


        $form.find('input[type=checkbox]').each(function () {
            const name = $(this).attr('name');
            if (name && name.startsWith('rules[') && !$(this).is(':checked')) {
                const path = name.replace(/\]/g, '').replace(/\[/g, '.').split('.').slice(1);

                let current = data.rules;
                let exists = true;
                for (let i = 0; i < path.length - 1; i++) {
                    if (current && typeof current === 'object' && current.hasOwnProperty(path[i])) {
                        current = current[path[i]];
                    } else {
                        exists = false;
                        break;
                    }
                }

                if (exists && (typeof current[path[path.length - 1]] === 'undefined')) {
                    setProperty(data.rules, path, '0');
                }
            }
        });

        $button.text('Saving...').prop('disabled', true);
        apiRequest('discounts', 'POST', data).done(reloadPage).fail((xhr) => {
            alert((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Error saving discount.');
            $button.text('Save Discount').prop('disabled', false);
        });
    });


    // EDIT
    mainContainer.on('click', '.wise-edit-discount', function (e) {
        e.preventDefault();
        const $link = $(this);
        const id = $link.data('id');
        const editRow = $(`#edit-discount-${id}`);
        const editCell = editRow.find('td');

        if ($link.text() === 'Close') {
            editRow.slideUp(200, () => editCell.empty());
            $link.text('Edit');
            return;
        }

        apiRequest(`discounts/${id}`, 'GET').done(data => {
            mainContainer.find('.wise-edit-form-row').not(editRow).slideUp(200).find('td').empty();
            mainContainer.find('.wise-edit-discount').not($link).text('Edit');

            const formHtml = $('#wise-discount-form-template').html();
            const $form = $(formHtml);

            $form.find('input[name="discount_id"]').val(data.id);
            $form.find('[name="discount_name"]').val(data.name);
            $form.find('.discount-type-selector').val(data.type);
            if (data.rules) {
                Object.entries(data.rules).forEach(([section, rules]) => {
                    if (!rules) return;
                    Object.entries(rules).forEach(([key, value]) => {
                        const elName = `rules[${section}][${key}]`;
                        const el = $form.find(`[name^="${elName}"]`);

                        if (Array.isArray(value)) {
                            const sectionType = types[section];
                            if (sectionType && typeof sectionType.fill === 'function' && sectionType.fill($form, key, value)) {
                                return;
                            }
                            const select = $form.find(`[name="${elName}[]"]`);
                            if (select.length > 0) {

                                // Handle product search select with pre-populated data
                                if (select.hasClass('wise-product-search') && data.rules?.common?.products_data) {
                                    data.rules.common.products_data.forEach(item => {
                                        select.append(new Option(item.text, item.id, true, true));
                                    });
                                }
                                select.val(value).trigger('change');
                            }
                        } else {
                            if (el.is(':radio')) el.filter(`[value="${value}"]`).prop('checked', true);
                            else if (el.is(':checkbox')) el.prop('checked', value == '1');
                            else {
                                el.val(value);
                                // If this is a rich text editor field, update it after initialization
                                if (el.hasClass('wise-rich-editor')) {
                                    setTimeout(() => {
                                        if (typeof wp !== 'undefined' && wp.editor && wp.editor.getEditor) {
                                            const editor = wp.editor.getEditor(el.attr('id'));
                                            if (editor && editor.setContent) {
                                                editor.setContent(value);
                                            }
                                        }
                                    }, 500);
                                }
                            }
                        }
                    });
                });
            }

            editCell.html($form);
            editRow.slideDown(200);
            toggleDiscountFields($form);
            initEnhancedSelects($form);
            $link.text('Close');
        });
    });

    // DELETE
    mainContainer.on('click', '.wise-delete-discount', function (e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to delete this discount?')) return;
        const id = $(this).data('id');
        apiRequest(`discounts/${id}`, 'DELETE').done(() => {
            $(`#discount-${id}, #edit-discount-${id}`).fadeOut(300, function () { $(this).remove(); });
        }).fail(() => alert('Error deleting discount.'));
    });

    // DUPLICATE
    mainContainer.on('click', '.wise-duplicate-discount', function (e) {
        e.preventDefault();
        const id = $(this).data('id');
        apiRequest(`discounts/${id}/duplicate`, 'POST').done(reloadPage).fail(() => alert('Error duplicating discount.'));
    });

    // TOGGLE ACTIVE
    mainContainer.on('change', '.wise-toggle-active', function () {
        const id = $(this).data('id');
        const isActive = $(this).is(':checked');
        apiRequest(`discounts/${id}/toggle-active`, 'POST', { is_active: isActive });
    });

    // SORTING (PRIORITY)
    $('#the-list').sortable({
        handle: '.wise-priority-handle',
        placeholder: 'ui-state-highlight',
        axis: 'y',
        update: (event, ui) => {
            const order = $('#the-list').sortable('toArray', { attribute: 'data-id' });
            apiRequest('discounts/update-priority', 'POST', { order: order })
                .done(() => {
                    $('#the-list .wise-priority-value').each((index, el) => $(el).text(index + 1));
                });
        }
    }).disableSelection();

    window.wiseDiscountAdmin = { apiRequest, toggle: toggleDiscountFields };
    
    /**
     * Validate discount form before submission.
     * @param {jQuery} $form - The form element.
     * @returns {boolean} - True if valid, false otherwise.
     */
    function validateDiscountForm($form) {
        const discountType = $form.find('.discount-type-selector').val();
        const errors = [];
        
        // Validate discount name
        const discountName = $form.find('[name="discount_name"]').val().trim();
        if (!discountName) {
            errors.push('Discount name is required.');
        }

        // "Selected products" or "Selected categories" with nothing chosen would save a rule that never applies
        const productCondition = $form.find('[name="rules[common][product_condition]"]:checked').val();
        if (productCondition === 'specific_products' && !($form.find('[name="rules[common][product_ids][]"]').val() || []).length) {
            errors.push('Choose at least one product, or pick All products.');
        }
        if (productCondition === 'specific_categories' && !($form.find('[name="rules[common][product_categories][]"]').val() || []).length) {
            errors.push('Choose at least one category, or pick All products.');
        }

        // Type-specific validation
        switch (discountType) {
            case 'simple':
                const simpleAmount = parseFloat($form.find('[name="rules[simple][amount]"]').val());
                if (isNaN(simpleAmount) || simpleAmount <= 0) {
                    errors.push('Simple discount amount must be greater than 0.');
                } else if (simpleAmount > 100 && $form.find('[name="rules[simple][discount_mode]"]:checked').val() !== 'fixed') {
                    errors.push('A percentage discount can be 100% at most.');
                }
                break;
                
            default:
                if (types[discountType] && typeof types[discountType].validate === 'function') {
                    types[discountType].validate($form, errors);
                }
                break;
        }

        // Validate date range if dates are set
        const availability = $form.find('[name="rules[common][availability]"]:checked').val();
        if (availability === 'scheduled' || availability === 'dates') {
            const startDate = $form.find('[name="rules[common][start_date]"]').val();
            const endDate = $form.find('[name="rules[common][end_date]"]').val();
            
            if (startDate && endDate) {
                if (new Date(startDate) > new Date(endDate)) {
                    errors.push('End date must be after start date.');
                }
            }
        }
        
        // Display errors if any
        if (errors.length > 0) {
            let errorMessage = 'Please fix the following errors:\n\n';
            errors.forEach((error, index) => {
                errorMessage += (index + 1) + '. ' + error + '\n';
            });
            alert(errorMessage);
            return false;
        }
        
        return true;
    }
});