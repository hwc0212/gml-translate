/**
 * GML Translation Editor — Manage translations per language
 *
 * @package GML_Translate
 * @since 2.7.0
 */
(function($) {
    'use strict';

    var state = {
        lang: '',
        langName: '',
        page: 1,
        search: '',
        filter: 'all',
        searchTimer: null
    };

    var i18n = gmlEditor.i18n;

    function scanError(message) {
        $('#gml-scan-error').prop('hidden', false).find('p').text(message);
    }
    function updateWorkStatus() {
        if (document.hidden || $('#gml-editor-modal').is(':visible') || !$('#gml-scan-state').length) return;
        return $.ajax({
            url: gmlEditor.ajaxUrl, method: 'POST', timeout: 15000,
            data: {action: 'gml_crawl_status', nonce: gmlEditor.nonce}
        }).done(function(response) {
            if (!response.success) return;
            var data = response.data;
            var labels = window.gmlTranslationStates || {};
            $('#gml-scan-state').text(labels[data.state] || data.state);
            $('#gml-crawl-bar').val(data.percent);
            $('#gml-crawl-text').text(data.processed + ' / ' + data.total);
            $('#gml-crawl-start').prop('hidden', !!data.running);
            $('#gml-crawl-stop').prop('hidden', !data.running);
            if (data.queue) {
                $('#gml-queue-state').text(labels[data.queue.state] || data.queue.state);
                $('#gml-queue-last').text(data.queue.last_activity_label);
            }
        });
    }
    $(document).on('click', '#gml-crawl-start, #gml-crawl-stop', function() {
        var button = $(this);
        var action = this.id === 'gml-crawl-start' ? 'start' : 'stop';
        button.prop('disabled', true);
        $('#gml-scan-error').prop('hidden', true);
        $.ajax({
            url: gmlEditor.ajaxUrl, method: 'POST', timeout: 15000,
            data: {action: 'gml_crawl_action', crawl_action: action, nonce: gmlEditor.nonce}
        }).done(function(response) {
            if (!response.success) {
                var error = response.data;
                scanError(typeof error === 'string' ? error : (error && error.message) || i18n.scanFailed);
                return;
            }
            updateWorkStatus();
        }).fail(function() {
            scanError(i18n.scanFailed);
        }).always(function() {
            button.prop('disabled', false);
        });
    });
    if ($('#gml-scan-state').length) {
        setInterval(updateWorkStatus, 15000);
    }

    // Open editor modal
    $(document).on('click', '.gml-open-editor', function() {
        state.lang = $(this).data('lang');
        state.langName = $(this).data('lang-name');
        state.page = 1;
        state.search = '';
        state.filter = 'all';

        $('#gml-editor-title').text(i18n.manageTranslations + ' — ' + state.langName);
        $('#gml-editor-search').val('').attr('placeholder', i18n.search);
        $('#gml-editor-filter').val('all');
        $('#gml-editor-modal').fadeIn(200);
        loadTranslations();
    });

    // Close modal
    $('#gml-editor-close').on('click', function() {
        $('#gml-editor-modal').fadeOut(200);
    });
    $('#gml-editor-modal').on('click', function(e) {
        if (e.target === this) $(this).fadeOut(200);
    });
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') $('#gml-editor-modal').fadeOut(200);
    });

    // Search with debounce
    $('#gml-editor-search').on('input', function() {
        clearTimeout(state.searchTimer);
        state.searchTimer = setTimeout(function() {
            state.search = $('#gml-editor-search').val();
            state.page = 1;
            loadTranslations();
        }, 400);
    });

    // Filter change
    $('#gml-editor-filter').on('change', function() {
        state.filter = $(this).val();
        state.page = 1;
        loadTranslations();
    });

    // Pagination
    $('#gml-editor-prev').on('click', function() {
        if (state.page > 1) { state.page--; loadTranslations(); }
    });
    $('#gml-editor-next').on('click', function() {
        if (!$(this).prop('disabled')) { state.page++; loadTranslations(); }
    });

    function loadTranslations() {
        var body = $('#gml-editor-body');
        body.html('<div style="padding:40px;text-align:center;color:#888;">' + i18n.loading + '</div>');

        $.post(gmlEditor.ajaxUrl, {
            action: 'gml_get_translations',
            nonce: gmlEditor.nonce,
            lang: state.lang,
            search: state.search,
            filter: state.filter,
            page: state.page
        }, function(r) {
            if (!r.success) return;
            var d = r.data;
            state.page = d.page;

            if (!d.rows || d.rows.length === 0) {
                body.html('<div style="padding:40px;text-align:center;color:#888;">' + i18n.noResults + '</div>');
                $('#gml-editor-info').text('');
                $('#gml-editor-prev, #gml-editor-next').prop('disabled', true);
                return;
            }

            var html = '<table style="width:100%;border-collapse:collapse;">';
            html += '<thead><tr style="background:#f9f9f9;">';
            html += '<th style="padding:10px 16px;text-align:left;border-bottom:1px solid #ddd;width:38%;">' + i18n.source + '</th>';
            html += '<th style="padding:10px 16px;text-align:left;border-bottom:1px solid #ddd;width:38%;">' + i18n.translation + '</th>';
            html += '<th style="padding:10px 16px;text-align:center;border-bottom:1px solid #ddd;width:8%;">' + i18n.status + '</th>';
            html += '<th style="padding:10px 16px;text-align:right;border-bottom:1px solid #ddd;width:16%;">' + i18n.actions + '</th>';
            html += '</tr></thead><tbody>';

            d.rows.forEach(function(row) {
                var statusBadge = row.status === 'manual'
                    ? '<span style="display:inline-block;padding:2px 8px;background:#e8f0fe;color:#1a73e8;border-radius:10px;font-size:11px;">M</span>'
                    : '<span style="display:inline-block;padding:2px 8px;background:#f0f0f0;color:#666;border-radius:10px;font-size:11px;">A</span>';

                var srcText = escHtml(row.source_text);
                var tgtText = escHtml(row.translated_text);
                if (srcText.length > 120) srcText = srcText.substring(0, 120) + '…';

                html += '<tr data-id="' + row.id + '" data-edit-snapshot="' + escHtml(row.edit_snapshot) + '" style="border-bottom:1px solid #f0f0f0;">';
                html += '<td style="padding:10px 16px;font-size:13px;color:#333;word-break:break-word;">' + srcText + '</td>';
                html += '<td class="gml-tgt-cell" style="padding:10px 16px;font-size:13px;word-break:break-word;">';
                html += '<span class="gml-tgt-text">' + tgtText + '</span>';
                html += '<textarea class="gml-tgt-input" style="display:none;width:100%;min-height:60px;padding:6px;border:1px solid #2271b1;border-radius:3px;font-size:13px;resize:vertical;">' + escHtml(row.translated_text) + '</textarea>';
                html += '</td>';
                html += '<td style="padding:10px 16px;text-align:center;">' + statusBadge + '</td>';
                html += '<td style="padding:10px 16px;text-align:right;white-space:nowrap;">';
                html += '<button type="button" class="button button-small gml-edit-btn">' + i18n.edit + '</button> ';
                html += '<button type="button" class="button button-small gml-save-btn" style="display:none;color:#00a32a;border-color:#00a32a;">' + i18n.save + '</button> ';
                html += '<button type="button" class="button button-small gml-cancel-btn" style="display:none;">' + i18n.cancel + '</button> ';
                html += '<button type="button" class="button button-small gml-del-btn" style="color:#d63638;border-color:#d63638;">' + i18n.delete + '</button>';
                html += '</td></tr>';
            });

            html += '</tbody></table>';
            body.html(html);

            // Page info
            var info = i18n.pageInfo.replace('%1$s', d.page).replace('%2$s', d.pages).replace('%3$s', d.total);
            $('#gml-editor-info').text(info);
            $('#gml-editor-prev').prop('disabled', d.page <= 1);
            $('#gml-editor-next').prop('disabled', d.page >= d.pages);
        });
    }

    var impactSequence = 0;
    function clearImpact(tr) {
        tr.data('impact-request', ++impactSequence).removeAttr('data-impact-snapshot');
        tr.find('.gml-impact').remove();
        tr.find('.gml-del-btn').removeData('confirm-delete').text(i18n.delete).prop('disabled', false);
        tr.find('.gml-save-btn').prop('disabled', false);
    }
    function showImpact(tr, deleting) {
        clearImpact(tr);
        var requestId = ++impactSequence;
        tr.data('impact-request', requestId);
        tr.find('.gml-save-btn, .gml-del-btn').prop('disabled', true);
        var panel = $('<div class="gml-impact" style="margin-top:10px;white-space:normal"></div>');
        panel.append($('<p role="status"></p>').text('Loading shared translation impact…'));
        tr.find('.gml-tgt-cell').append(panel);
        $.ajax({url: gmlEditor.ajaxUrl, method: 'POST', timeout: 15000, data: {
            action: 'gml_translation_impact', nonce: gmlEditor.nonce, id: tr.data('id')
        }}).done(function(r) {
            if (!document.documentElement.contains(tr[0]) || tr.data('impact-request') !== requestId) return;
            if (!r.success || r.data.edit_snapshot !== tr.attr('data-edit-snapshot')) {
                panel.empty().append($('<p role="alert"></p>').text(r.success ? 'Translation changed. Refresh and review it again.' : (typeof r.data === 'string' ? r.data : 'Impact unavailable. No changes were made.')));
                return;
            }
            var data = r.data;
            tr.attr('data-impact-snapshot', data.impact_snapshot);
            panel.empty().append($('<p></p>').text('Shared translation — ' + data.target_lang + ' / ' + data.context_type));
            panel.append($('<p></p>').text(data.scope));
            var details = $('<details open></details>').append($('<summary></summary>').text('Current stored references (' + data.resources.length + ')'));
            var list = $('<ul style="max-height:220px;overflow:auto"></ul>');
            data.resources.forEach(function(ref) {
                var item = $('<li></li>');
                item.append($('<code></code>').text(ref.resource_key));
                item.append(document.createTextNode(' — ' + ref.context_type + (ref.context_key ? ' / ' + ref.context_key : '') + '; manifest ' + ref.manifest_generation + '; global ' + ref.global_generation + '; ' + ref.discovery_state));
                list.append(item);
            });
            if (!data.resources.length) list.append($('<li></li>').text('No current stored references. The shared asset will still be changed.'));
            panel.append(details.append(list));
            var ack = $('<input type="checkbox" class="gml-impact-confirm">');
            panel.append($('<label></label>').append(ack).append(document.createTextNode(deleting ? ' I reviewed the shared impact and allow deletion and cache side effects.' : ' I reviewed the shared impact and allow saving and cache side effects.')));
            ack.on('change', function() { tr.find(deleting ? '.gml-del-btn' : '.gml-save-btn').prop('disabled', !this.checked); });
            if (deleting) tr.find('.gml-del-btn').data('confirm-delete', true).text('Confirm deletion');
        }).fail(function() {
            if (tr.data('impact-request') === requestId) panel.empty().append($('<p role="alert"></p>').text('Impact request failed. No changes were made; cancel and try again.'));
        });
    }

    $(document).on('click', '.gml-edit-btn', function() {
        var tr = $(this).closest('tr');
        tr.find('.gml-tgt-text').hide();
        tr.find('.gml-tgt-input').show().focus();
        tr.find('.gml-edit-btn').hide();
        tr.find('.gml-save-btn, .gml-cancel-btn').show();
        showImpact(tr, false);
    });
    $(document).on('click', '.gml-cancel-btn', function() {
        var tr = $(this).closest('tr');
        clearImpact(tr);
        tr.find('.gml-tgt-input').val(tr.find('.gml-tgt-text').text()).hide();
        tr.find('.gml-tgt-text').show();
        tr.find('.gml-save-btn, .gml-cancel-btn').hide();
        tr.find('.gml-edit-btn').show();
    });
    $(document).on('click', '.gml-save-btn', function() {
        var btn = $(this), tr = btn.closest('tr');
        if (!tr.find('.gml-impact-confirm').prop('checked')) return;
        var newText = tr.find('.gml-tgt-input').val();
        btn.prop('disabled', true).text('...');
        $.ajax({url: gmlEditor.ajaxUrl, method: 'POST', timeout: 15000, data: {
            action: 'gml_save_translation', nonce: gmlEditor.nonce, id: tr.data('id'),
            edit_snapshot: tr.attr('data-edit-snapshot'),
            impact_snapshot: tr.attr('data-impact-snapshot'), shared_confirmation: '1', translated_text: newText
        }}).done(function(r) {
            if (!r.success) { window.alert(typeof r.data === 'string' ? r.data : 'Save failed. Refresh and review the current translation.'); return; }
            tr.attr('data-edit-snapshot', r.data.edit_snapshot);
            tr.find('.gml-tgt-text').text(newText).show();
            tr.find('.gml-tgt-input').hide();
            tr.find('.gml-save-btn, .gml-cancel-btn').hide();
            tr.find('.gml-edit-btn').show();
            tr.find('td:eq(2)').html('<span style="display:inline-block;padding:2px 8px;background:#e8f0fe;color:#1a73e8;border-radius:10px;font-size:11px;">M</span>');
            clearImpact(tr);
        }).fail(function() { window.alert('Save response unavailable. Refresh to check the stored result before retrying.'); })
          .always(function() { btn.prop('disabled', false).text(i18n.save); });
    });
    $(document).on('click', '.gml-del-btn', function() {
        var tr = $(this).closest('tr'), btn = $(this);
        if (!btn.data('confirm-delete')) {
            tr.find('.gml-cancel-btn').show();
            showImpact(tr, true); return;
        }
        if (!tr.find('.gml-impact-confirm').prop('checked') || !window.confirm(i18n.confirmDelete)) return;
        btn.prop('disabled', true);
        $.ajax({url: gmlEditor.ajaxUrl, method: 'POST', timeout: 15000, data: {
            action: 'gml_delete_translation', nonce: gmlEditor.nonce, id: tr.data('id'),
            edit_snapshot: tr.attr('data-edit-snapshot'),
            impact_snapshot: tr.attr('data-impact-snapshot'), shared_confirmation: '1'
        }}).done(function(r) {
            if (r.success) tr.remove();
            else window.alert(typeof r.data === 'string' ? r.data : 'Delete failed. Refresh and review the current translation.');
        }).fail(function() { window.alert('Delete response unavailable. Refresh to check the stored result before retrying.'); })
          .always(function() { btn.prop('disabled', false); });
    });

    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

})(jQuery);
