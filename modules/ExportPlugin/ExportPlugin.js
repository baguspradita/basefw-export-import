(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var root = MyApp.$me();
    var view = root.hasClass('export-plugin-view') ? root : (root.find('.export-plugin-view').length ? root.find('.export-plugin-view') : root);
    var alertTimer = null;
    var toastInstance = null;

    function showToast(message, type) {
        var toastEl = view.find('.toast-placement-ex');
        if (!toastEl.length) {
            return;
        }

        var bgClass = type ? ('bg-' + type) : 'bg-success';
        toastEl.removeClass('bg-primary bg-secondary bg-success bg-danger bg-warning bg-info bg-dark').addClass(bgClass);
        toastEl.find('.export-toast-body').html(message);

        if (window.bootstrap && bootstrap.Toast) {
            if (!toastInstance) {
                toastInstance = new bootstrap.Toast(toastEl[0], { delay: 5000 });
            }
            toastInstance.show();
        } else {
            toastEl.addClass('show');
            setTimeout(function() {
                toastEl.removeClass('show');
            }, 5000);
        }
    }

    var allModulesData = [];
    var allTablesData = [];
    var detectedTablesSet = new Set();

    function clearForm() {
        view.find('.input-plugin-id').val('');
        view.find('.input-plugin-name').val('');
        view.find('.input-plugin-desc').val('');
        view.find('.input-target-menu').val('');
        view.find('.module-checkbox').prop('checked', false);
        view.find('.module-item-checkbox').removeClass('is-selected');
        view.find('.selected-module-count').text('0');
        view.find('.selected-modules-chips').empty();
        renderFilesList([]);
        renderTablesList([], []);
        updateTableSelectionState();
    }

    function csrf() {
        return $('meta[name="csrf-token"]').attr('content') || MyApp.csrfToken || '';
    }

    function showAlert(message, type, autoDismissMs) {
        if (alertTimer) {
            clearTimeout(alertTimer);
            alertTimer = null;
        }

        var alertType = type || 'info';
        var iconClass = 'bx-info-circle';
        if (alertType === 'success') {
            iconClass = 'bx-check-circle';
        } else if (alertType === 'danger') {
            iconClass = 'bx-error-circle';
        } else if (alertType === 'warning') {
            iconClass = 'bx-error';
        }

        var alertEl = view.find('.alert-feedback');
        var iconEl = alertEl.find('.alert-icon');
        if (iconEl.length) {
            iconEl.removeClass('bx-info-circle bx-check-circle bx-error-circle bx-error').addClass(iconClass);
        }

        alertEl
            .removeClass('d-none alert-info alert-success alert-danger alert-warning')
            .addClass('alert-' + alertType)
            .find('.feedback-message').html(message);

        if (autoDismissMs && autoDismissMs > 0) {
            alertTimer = setTimeout(function() {
                hideAlert();
            }, autoDismissMs);
        }
    }

    function hideAlert() {
        if (alertTimer) {
            clearTimeout(alertTimer);
            alertTimer = null;
        }
        view.find('.alert-feedback').addClass('d-none').find('.feedback-message').html('');
    }

    function updateTableSelectionState() {
        var totalCount = view.find('.table-item').length;
        var checkedBoxes = view.find('.table-checkbox:checked');
        var selectedCount = checkedBoxes.length;

        view.find('.selected-table-count').text(selectedCount);
        view.find('.total-table-count').text(totalCount);

        view.find('.table-item').each(function() {
            var isChecked = $(this).find('.table-checkbox').is(':checked');
            $(this).toggleClass('is-selected', isChecked);
        });

        var btnAll = view.find('.btn-select-all-tables');
        var btnDetected = view.find('.btn-select-detected-tables');
        var btnClear = view.find('.btn-clear-tables');
        var badge = view.find('.selection-preset-badge');

        btnAll.removeClass('active');
        btnDetected.removeClass('active');
        btnClear.removeClass('active');
        badge.removeClass('bg-label-primary bg-label-info bg-label-secondary bg-label-warning');

        var detectedCount = detectedTablesSet ? detectedTablesSet.size : 0;
        var isExactDetected = false;
        if (detectedCount > 0 && selectedCount === detectedCount) {
            var allMatch = true;
            checkedBoxes.each(function() {
                if (!detectedTablesSet.has($(this).val())) {
                    allMatch = false;
                    return false;
                }
            });
            isExactDetected = allMatch;
        }

        if (selectedCount === 0) {
            btnClear.addClass('active');
            badge.addClass('bg-label-secondary').text('Kosong');
        } else if (totalCount > 0 && selectedCount === totalCount) {
            btnAll.addClass('active');
            badge.addClass('bg-label-primary').text('Semua');
        } else if (isExactDetected) {
            btnDetected.addClass('active');
            badge.addClass('bg-label-info').text('Terdeteksi (' + detectedCount + ')');
        } else {
            badge.addClass('bg-label-warning').text('Kustom');
        }
    }

    function renderTablesList(tables, detected) {
        allTablesData = tables || [];
        detectedTablesSet = new Set(detected || []);
        var container = view.find('.tables-checklist-container');

        if (!tables || tables.length === 0) {
            container.html('<div class="text-center py-4 text-muted fst-italic">Tidak ada tabel database yang ditemukan.</div>');
            updateTableSelectionState();
            return;
        }

        var html = '';
        $.each(tables, function(i, tbl) {
            var isDetected = detectedTablesSet.has(tbl.name);
            var checkedAttr = isDetected ? 'checked' : '';
            var detectedClass = isDetected ? 'is-detected' : '';
            var selectedClass = isDetected ? 'is-selected' : '';
            var detectedBadge = isDetected ? '<span class="badge bg-label-success"><i class="bx bx-check-double me-1"></i>Terdeteksi</span>' : '';

            html += '<div class="table-item ' + detectedClass + ' ' + selectedClass + '" data-table="' + tbl.name + '">';
            html += '  <div class="d-flex align-items-center">';
            html += '    <input class="form-check-input table-checkbox" type="checkbox" id="tbl_chk_' + i + '" value="' + tbl.name + '" ' + checkedAttr + '>';
            html += '    <label class="form-check-label table-name ms-2 cursor-pointer" for="tbl_chk_' + i + '">' + tbl.name + '</label>';
            html += '  </div>';
            html += '  <div class="table-meta-badges">';
            html += detectedBadge;
            html += '    <span class="badge bg-label-primary"><i class="bx bx-code-curly me-1"></i>Skema DDL Saja</span>';
            html += '    <span class="badge bg-label-secondary">' + tbl.size_label + '</span>';
            html += '  </div>';
            html += '</div>';
        });

        container.html(html);
        updateTableSelectionState();
    }

    function renderFilesList(files) {
        var container = view.find('.module-files-list');
        var badge = view.find('.file-count-badge');

        if (!files || files.length === 0) {
            badge.text('0 file');
            container.html('<p class="text-muted small mb-0 fst-italic">Pilih modul di atas untuk melihat berkas terkait.</p>');
            return;
        }

        badge.text(files.length + ' file');
        var html = '';
        $.each(files, function(_, f) {
            var modTag = f.module ? ('<span class="badge bg-label-info file-module-badge me-2">' + f.module + '</span>') : '';
            html += '<div class="file-item">';
            html += '  <span class="file-path d-flex align-items-center flex-grow-1 overflow-hidden me-2">' + modTag + '<i class="bx bx-file text-muted me-1"></i><span class="text-truncate">' + f.path + '</span></span>';
            html += '  <span class="badge bg-label-secondary flex-shrink-0">' + f.size_label + '</span>';
            html += '</div>';
        });
        container.html(html);
    }

    function renderModulesChecklist(modules, selectedSet) {
        var container = view.find('.modules-checklist-container');
        if (!modules || modules.length === 0) {
            container.html('<div class="text-center py-3 text-muted fst-italic">Tidak ada modul add-on yang tersedia untuk diekspor.</div>');
            return;
        }

        var html = '';
        $.each(modules, function(i, mod) {
            var isDir = mod.dir_exists !== false;
            var isChecked = isDir && selectedSet && selectedSet.has(mod.module);
            var checkedAttr = isChecked ? 'checked' : '';
            var disabledAttr = isDir ? '' : 'disabled';
            var selectedClass = isChecked ? 'is-selected' : '';
            var disabledClass = isDir ? '' : 'disabled';
            var statusNote = isDir ? '' : ' <span class="badge bg-label-danger py-0 px-1 ms-1">folder tidak ditemukan</span>';

            var menuTitle = mod.menu ? mod.menu.replace(/^[0-9]+;/, '').replace(/\/$/, '') : 'Root';
            if (!menuTitle) menuTitle = 'Root';

            html += '<div class="module-item-checkbox ' + selectedClass + ' ' + disabledClass + '" data-module="' + mod.module + '" data-name="' + (mod.name || mod.module) + '" data-id="' + mod.module_id + '">';
            html += '  <div class="d-flex align-items-center flex-grow-1 overflow-hidden me-2">';
            html += '    <input class="form-check-input module-checkbox" type="checkbox" id="mod_chk_' + i + '" value="' + mod.module + '" data-id="' + mod.module_id + '" data-name="' + (mod.name || mod.module) + '" data-menu="' + (mod.menu || '') + '" ' + checkedAttr + ' ' + disabledAttr + '>';
            html += '    <label class="form-check-label module-name ms-2 cursor-pointer text-truncate" for="mod_chk_' + i + '">';
            html += '      <span class="fw-medium text-dark">' + mod.name + '</span>';
            html += '      <span class="text-muted small font-monospace ms-1">(' + mod.module + ')</span>' + statusNote;
            html += '    </label>';
            html += '  </div>';
            html += '  <div class="module-meta-badges flex-shrink-0">';
            html += '    <span class="badge bg-label-info text-truncate" style="max-width: 140px;" title="' + (mod.menu || '') + '"><i class="bx bx-menu me-1"></i>' + menuTitle + '</span>';
            html += '  </div>';
            html += '</div>';
        });

        container.html(html);
    }
    var renderModulesList = renderModulesChecklist;

    function renderSelectedChips(selectedMods) {
        var chipsContainer = view.find('.selected-modules-chips');
        if (!selectedMods || selectedMods.length === 0) {
            chipsContainer.empty();
            return;
        }

        var modMap = {};
        $.each(allModulesData, function(_, m) {
            modMap[m.module] = m;
        });

        var html = '';
        $.each(selectedMods, function(_, modName) {
            var m = modMap[modName];
            var displayName = m ? m.name : modName;
            html += '<span class="badge bg-label-primary module-badge-chip d-inline-flex align-items-center py-1 px-2" data-module="' + modName + '">';
            html += '  <i class="bx bx-cube me-1"></i><span>' + displayName + '</span>';
            html += '  <i class="bx bx-x ms-1 cursor-pointer btn-remove-chip" data-module="' + modName + '" title="Hapus modul ini"></i>';
            html += '</span>';
        });
        chipsContainer.html(html);
    }

    function handleModuleSelectionChange() {
        var selectedMods = [];
        view.find('.module-checkbox:checked').each(function() {
            selectedMods.push($(this).val());
        });

        view.find('.selected-module-count').text(selectedMods.length);

        view.find('.module-item-checkbox').each(function() {
            var isChecked = $(this).find('.module-checkbox').is(':checked');
            $(this).toggleClass('is-selected', isChecked);
        });

        renderSelectedChips(selectedMods);

        if (selectedMods.length === 0) {
            view.find('.input-plugin-id').val('');
            view.find('.input-plugin-name').val('');
            view.find('.input-plugin-desc').val('');
            view.find('.input-target-menu').val('');
            renderFilesList([]);
            renderTablesList([], []);
            hideAlert();
        } else {
            loadModuleDetails(selectedMods);
        }
    }

    function loadModules(modulesToSelect) {
        var container = view.find('.modules-checklist-container');
        container.html('<div class="text-center py-3 text-muted fst-italic"><span class="spinner-border spinner-border-sm me-1" role="status"></span> Memuat daftar modul...</div>');

        $.ajax({
            url: 'service.php',
            type: 'GET',
            dataType: 'json',
            data: { Module: 'ExportPlugin', option: 'admin', action: 'getModules' }
        }).done(function(resp) {
            if (resp.success && resp.data) {
                allModulesData = resp.data || [];
                if (allModulesData.length === 0) {
                    container.html('<div class="text-center py-3 text-muted fst-italic">Tidak ada modul yang ditemukan.</div>');
                    return;
                }

                var toSelectSet = new Set();
                if (Array.isArray(modulesToSelect)) {
                    modulesToSelect.forEach(function(m) { toSelectSet.add(m); });
                } else if (typeof modulesToSelect === 'string' && modulesToSelect) {
                    toSelectSet.add(modulesToSelect);
                }

                renderModulesList(allModulesData, toSelectSet);
                handleModuleSelectionChange();
            } else {
                showAlert(resp.msg || 'Gagal memuat daftar modul', 'danger');
                container.html('<div class="text-center py-3 text-danger fst-italic">Gagal memuat modul</div>');
            }
        }).fail(function() {
            showAlert('Gagal menghubungi server untuk daftar modul', 'danger');
            container.html('<div class="text-center py-3 text-danger fst-italic">Gagal memuat modul</div>');
        });
    }

    function loadModuleDetails(selectedMods) {
        if (!selectedMods) {
            return;
        }
        if (!Array.isArray(selectedMods)) {
            selectedMods = [selectedMods];
        }
        if (selectedMods.length === 0) {
            return;
        }

        var isSingle = selectedMods.length === 1;
        var loadingMsg = isSingle
            ? ('Menganalisis modul ' + selectedMods[0] + '...')
            : ('Menganalisis ' + selectedMods.length + ' modul terpilih...');
        showAlert(loadingMsg, 'info');

        $.ajax({
            url: 'service.php',
            type: 'GET',
            dataType: 'json',
            data: {
                Module: 'ExportPlugin',
                option: 'admin',
                action: 'getModuleDetails',
                modules: JSON.stringify(selectedMods)
            }
        }).done(function(resp) {
            if (resp.success) {
                hideAlert();
                var modulesList = resp.modules || (resp.module ? [resp.module] : []);

                if (modulesList.length === 1) {
                    var mod = modulesList[0];
                    view.find('.input-plugin-id').val(mod.module_id);
                    view.find('.input-plugin-name').val(mod.name);
                    view.find('.input-plugin-desc').val(mod.description || '');
                    view.find('.input-target-menu').val(mod.menu || '030;Administrator/');
                } else if (modulesList.length > 1) {
                    var combinedNames = modulesList.map(function(m) { return m.name; }).join(', ');
                    var slugPart = selectedMods.slice(0, 3).map(function(s) {
                        return s.toLowerCase().replace(/[^a-z0-9]+/g, '-');
                    }).join('-');

                    var defaultPluginId = 'bundle-' + slugPart;
                    if (defaultPluginId.length > 40) {
                        defaultPluginId = defaultPluginId.substring(0, 40).replace(/-$/, '');
                    }

                    view.find('.input-plugin-id').val(defaultPluginId);
                    view.find('.input-plugin-name').val('Bundle: ' + (combinedNames.length > 45 ? combinedNames.substring(0, 45) + '...' : combinedNames));
                    view.find('.input-plugin-desc').val('Bundle ekspor ' + modulesList.length + ' modul: ' + combinedNames);
                    var firstMenu = modulesList[0].menu || '030;Administrator/';
                    view.find('.input-target-menu').val(firstMenu);
                }

                renderFilesList(resp.all_files || resp.files || []);
                renderTablesList(resp.all_tables || [], resp.detected_tables || []);

                var detCount = (resp.detected_tables && resp.detected_tables.length) ? resp.detected_tables.length : 0;
                var detMsg = detCount > 0
                    ? ('Terdeteksi ' + detCount + ' tabel terkait ' + modulesList.length + ' modul terpilih (' + resp.detected_tables.join(', ') + ').')
                    : ('Tidak ada tabel database yang terdeteksi otomatis pada kode modul terpilih.');
                showAlert(detMsg, detCount > 0 ? 'success' : 'info');
            } else {
                showAlert(resp.msg || 'Gagal menganalisis modul terpilih', 'danger');
            }
        }).fail(function() {
            showAlert('Gagal memuat detail modul dari server', 'danger');
        });
    }

    function triggerDownload(url, filename) {
        var fileToDownload = filename;
        if (!fileToDownload && url) {
            var match = url.match(/[?&]file=([^&]+)/);
            if (match && match[1]) {
                fileToDownload = decodeURIComponent(match[1]);
            }
        }
        var form = $('<form method="post" action="service.php" style="display:none;"></form>');
        form.append('<input type="hidden" name="Module" value="ExportPlugin">');
        form.append('<input type="hidden" name="option" value="admin">');
        form.append('<input type="hidden" name="action" value="download">');
        form.append('<input type="hidden" name="file" value="' + (fileToDownload || '') + '">');
        form.append('<input type="hidden" name="_csrf_token" value="' + csrf() + '">');
        $('body').append(form);
        form.submit();
        setTimeout(function() { form.remove(); }, 1000);
    }

    // Events
    root.off('.exportplugin');

    root.on('click.exportplugin', '.btn-refresh', function() {
        hideAlert();
        var selected = [];
        view.find('.module-checkbox:checked').each(function() {
            selected.push($(this).val());
        });
        loadModules(selected);
    });

    root.on('keyup.exportplugin input.exportplugin', '.filter-module-input', function() {
        var query = $(this).val().toLowerCase().trim();
        view.find('.module-item-checkbox').each(function() {
            var mod = ($(this).data('module') || '').toLowerCase();
            var name = ($(this).data('name') || '').toLowerCase();
            if (mod.indexOf(query) !== -1 || name.indexOf(query) !== -1) {
                $(this).removeClass('d-none');
            } else {
                $(this).addClass('d-none');
            }
        });
    });

    root.on('click.exportplugin', '.btn-select-all-modules', function() {
        view.find('.module-item-checkbox:not(.disabled):not(.d-none) .module-checkbox').prop('checked', true);
        handleModuleSelectionChange();
    });

    root.on('click.exportplugin', '.btn-clear-modules', function() {
        view.find('.module-checkbox').prop('checked', false);
        handleModuleSelectionChange();
    });

    root.on('click.exportplugin', '.module-item-checkbox', function(e) {
        if ($(this).hasClass('disabled')) {
            return;
        }
        if ($(e.target).is('input[type="checkbox"]')) {
            handleModuleSelectionChange();
            return;
        }
        var chk = $(this).find('.module-checkbox');
        chk.prop('checked', !chk.prop('checked'));
        handleModuleSelectionChange();
    });

    root.on('change.exportplugin', '.module-checkbox', function() {
        handleModuleSelectionChange();
    });

    root.on('click.exportplugin', '.btn-remove-chip', function(e) {
        e.stopPropagation();
        var modName = $(this).data('module');
        if (modName) {
            view.find('.module-checkbox[value="' + modName + '"]').prop('checked', false);
            handleModuleSelectionChange();
        }
    });

    // Delegated clicks on table item to toggle checkbox easily
    root.on('click.exportplugin', '.table-item', function(e) {
        if ($(e.target).is('input[type="checkbox"]')) {
            updateTableSelectionState();
            return;
        }
        var chk = $(this).find('.table-checkbox');
        chk.prop('checked', !chk.prop('checked'));
        updateTableSelectionState();
    });

    root.on('change.exportplugin', '.table-checkbox', function() {
        updateTableSelectionState();
    });

    root.on('click.exportplugin', '.btn-select-all-tables', function() {
        view.find('.table-checkbox').prop('checked', true);
        updateTableSelectionState();
    });

    root.on('click.exportplugin', '.btn-select-detected-tables', function() {
        view.find('.table-checkbox').prop('checked', false);
        view.find('.table-item.is-detected .table-checkbox').prop('checked', true);
        updateTableSelectionState();
    });

    root.on('click.exportplugin', '.btn-clear-tables', function() {
        view.find('.table-checkbox').prop('checked', false);
        updateTableSelectionState();
    });

    root.on('keyup.exportplugin', '.filter-table-input', function() {
        var query = $(this).val().toLowerCase().trim();
        view.find('.table-item').each(function() {
            var tbl = $(this).data('table') || '';
            if (tbl.toLowerCase().indexOf(query) !== -1) {
                $(this).removeClass('d-none');
            } else {
                $(this).addClass('d-none');
            }
        });
    });

    root.on('click.exportplugin', '.alert-feedback .btn-close', function() {
        hideAlert();
    });

    root.on('click.exportplugin', '.toast .btn-close', function() {
        if (toastInstance) {
            toastInstance.hide();
        } else {
            view.find('.toast-placement-ex').removeClass('show');
        }
    });

    root.on('click.exportplugin', '.btn-build-package', function() {
        var selectedMods = [];
        view.find('.module-checkbox:checked').each(function() {
            selectedMods.push($(this).val());
        });

        if (selectedMods.length === 0) {
            showAlert('Silahkan pilih minimal 1 modul yang akan diekspor terlebih dahulu!', 'warning');
            view.find('.filter-module-input').focus();
            return;
        }

        var pluginId = view.find('.input-plugin-id').val().trim();
        var pluginName = view.find('.input-plugin-name').val().trim();
        var versionInput = view.find('.input-plugin-version');
        var version = (versionInput.length && versionInput.val()) ? versionInput.val().trim() : '1.0.0';
        var authorInput = view.find('.input-plugin-author');
        var defaultAuthor = (window.MyApp && MyApp.userData && (MyApp.userData.nama || MyApp.userData.username)) ? (MyApp.userData.nama || MyApp.userData.username) : 'Administrator';
        var author = (authorInput.length && authorInput.val()) ? authorInput.val().trim() : defaultAuthor;
        var targetMenu = view.find('.input-target-menu').val().trim();
        var description = view.find('.input-plugin-desc').val().trim();

        if (!pluginId || !pluginName) {
            showAlert('Plugin ID dan Nama Plugin wajib diisi!', 'warning');
            return;
        }

        var exportMode = selectedMods.length > 1 ? 'bundle' : 'single';

        var payload = {
            Module: 'ExportPlugin',
            option: 'admin',
            action: 'buildPackage',
            _csrf_token: csrf(),
            export_mode: exportMode,
            modules: JSON.stringify(selectedMods),
            module: selectedMods[0],
            plugin_id: pluginId,
            name: pluginName,
            version: version,
            author: author,
            target_menu: targetMenu,
            description: description,
            include_data: 0
        };

        var selectedTables = [];
        view.find('.table-checkbox:checked').each(function() {
            selectedTables.push($(this).val());
        });
        payload.tables = JSON.stringify(selectedTables);

        var btn = $(this);
        var originalText = btn.html();
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2" role="status"></span> Mengemas Paket...');
        showAlert('Sedang memproses skema DDL tabel bersih, manifest, dan mengompres berkas...', 'info');

        $.ajax({
            url: 'service.php',
            type: 'POST',
            dataType: 'json',
            data: payload
        }).done(function(resp) {
            btn.prop('disabled', false).html(originalText);
            if (resp.success) {
                var itemLabel = 'Paket plugin <strong>' + resp.file_name + '</strong>';

                var bannerMsg = '<strong>Berhasil!</strong> ' + itemLabel + ' (' + resp.file_size_label + ') dengan struktur tabel bersih berhasil dibuat dan otomatis diunduh. ' +
                    '<a href="javascript:void(0);" class="alert-link ms-2 text-decoration-underline btn-redownload-plugin" data-file="' + resp.file_name + '"><i class="bx bx-download me-1"></i>Unduh Ulang</a>';
                showAlert(bannerMsg, 'success', 8000);

                var toastMsg = '<strong>Ekspor berhasil!</strong> ' + itemLabel + ' (' + resp.file_size_label + ') diekspor dengan struktur tabel bersih dan otomatis diunduh.';
                showToast(toastMsg, 'success');

                // Trigger download automatically
                triggerDownload(resp.download_url, resp.file_name);
            } else {
                showAlert(resp.msg || 'Gagal membuat paket plugin', 'danger');
            }
        }).fail(function(xhr) {
            btn.prop('disabled', false).html(originalText);
            showAlert('Terjadi kesalahan saat memproses paket plugin: ' + (xhr.statusText || 'Server Error'), 'danger');
        });
    });

    root.on('click.exportplugin', '.btn-redownload-plugin', function(e) {
        if (e && e.preventDefault) {
            e.preventDefault();
        }
        var fn = $(this).data('file');
        if (fn) {
            triggerDownload(null, fn);
        }
    });

    // Inisialisasi
    updateTableSelectionState();
    loadModules();
})();

//# sourceURL=ExportPlugin.js