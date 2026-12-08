(function() {
    try {
        var d = Object.getOwnPropertyDescriptor(String.prototype, 'setTokens');
        if (d && d.enumerable) {
            Object.defineProperty(String.prototype, 'setTokens', {
                value: d.value,
                writable: true,
                configurable: true,
                enumerable: false
            });
        }
    } catch (e) {}

    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var root = MyApp.$me();
    var view = root.hasClass('plugin-management-view') ? root : (root.find('.plugin-management-view').length ? root.find('.plugin-management-view') : root);

    var installModalEl = view.find('.modal-install-plugin');
    var installModal = null;
    if (window.bootstrap && bootstrap.Modal && installModalEl.length) {
        installModal = new bootstrap.Modal(installModalEl[0]);
    }

    var uninstallModalEl = view.find('.modal-uninstall-plugin');
    var uninstallModal = null;
    if (window.bootstrap && bootstrap.Modal && uninstallModalEl.length) {
        uninstallModal = new bootstrap.Modal(uninstallModalEl[0]);
    }

    var statusModalEl = view.find('.modal-confirm-status');
    var statusModal = null;
    if (window.bootstrap && bootstrap.Modal && statusModalEl.length) {
        statusModal = new bootstrap.Modal(statusModalEl[0]);
    }

    var table = null;
    var pendingUninstallId = null;
    var pendingStatusPluginId = null;
    var pendingTargetStatus = null;
    var alertTimer = null;
    var toastInstance = null;

    function csrf() {
        return $('meta[name="csrf-token"]').attr('content') || MyApp.csrfToken || '';
    }

    function showToast(message, type) {
        var toastEl = view.find('.toast-placement-ex');
        if (!toastEl.length) {
            return;
        }

        var bgClass = type ? ('bg-' + type) : 'bg-success';
        var iconClass = 'bx-check-circle';
        var toastTitle = 'Notifikasi';
        if (type === 'danger') {
            iconClass = 'bx-error-circle';
            toastTitle = 'Gagal';
        } else if (type === 'warning') {
            iconClass = 'bx-error';
            toastTitle = 'Peringatan';
        } else if (type === 'info') {
            iconClass = 'bx-info-circle';
            toastTitle = 'Informasi';
        } else {
            toastTitle = 'Berhasil';
        }

        toastEl.removeClass('bg-primary bg-secondary bg-success bg-danger bg-warning bg-info bg-dark').addClass(bgClass);
        toastEl.find('.toast-icon').removeClass('bx-check-circle bx-error-circle bx-error bx-info-circle').addClass(iconClass);
        toastEl.find('.toast-title').text(toastTitle);
        toastEl.find('.plugin-toast-body').html(message);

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

        var alertEl = view.find('.alert-plugin-feedback');
        var iconEl = alertEl.find('.alert-icon');
        if (iconEl.length) {
            iconEl.removeClass('bx-info-circle bx-check-circle bx-error-circle bx-error').addClass(iconClass);
        }

        alertEl
            .removeClass('d-none alert-info alert-success alert-danger alert-warning')
            .addClass('alert-' + alertType)
            .find('.feedback-msg').html(message);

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
        view.find('.alert-plugin-feedback').addClass('d-none').find('.feedback-msg').html('');
    }

    function showModalAlert(message, type) {
        var alertType = type || 'danger';
        var iconClass = 'bx-error-circle';
        if (alertType === 'success') {
            iconClass = 'bx-check-circle';
        } else if (alertType === 'warning') {
            iconClass = 'bx-error';
        } else if (alertType === 'info') {
            iconClass = 'bx-info-circle';
        }

        var modalAlert = view.find('.modal-install-feedback');
        var iconEl = modalAlert.find('.modal-feedback-icon');
        if (iconEl.length) {
            iconEl.removeClass('bx-info-circle bx-check-circle bx-error-circle bx-error').addClass(iconClass);
        }

        modalAlert
            .removeClass('d-none alert-info alert-success alert-danger alert-warning')
            .addClass('alert-' + alertType)
            .find('.modal-feedback-msg').html(message);
    }

    function hideModalAlert() {
        view.find('.modal-install-feedback').addClass('d-none').find('.modal-feedback-msg').html('');
    }

    function updateStats(stats) {
        if (!stats) return;
        view.find('.stat-total-plugins').text(stats.total || 0);
        view.find('.stat-active-plugins').text(stats.active || 0);
        view.find('.stat-inactive-plugins').text(stats.inactive || 0);
    }

    function actionButtons(row) {
        var isCore = ['plugin', 'export-plugin', 'code-module', 'dashboard'].indexOf(row.plugin_id) !== -1;
        var isActive = parseInt(row.status, 10) === 1;
        var rawName = row.name || row.plugin_id;
        var escapedName = $('<div>').text(rawName).html().replace(/"/g, '&quot;');

        var toggleBtn = '';
        if (isActive) {
            toggleBtn = '<button type="button" class="btn btn-sm btn-label-warning btn-toggle-status" data-id="' + row.plugin_id + '" data-name="' + escapedName + '" data-status="0" title="Nonaktifkan Plugin">' +
                        '<i class="bx bx-power-off"></i></button>';
        } else {
            toggleBtn = '<button type="button" class="btn btn-sm btn-label-success btn-toggle-status" data-id="' + row.plugin_id + '" data-name="' + escapedName + '" data-status="1" title="Aktifkan Plugin">' +
                        '<i class="bx bx-check"></i></button>';
        }

        var uninstallBtn = '';
        if (!isCore) {
            uninstallBtn = '<button type="button" class="btn btn-sm btn-label-danger btn-open-uninstall-modal" ' +
                           'data-id="' + row.plugin_id + '" data-name="' + escapedName + '" data-tables="' + row.tables_count + '" title="Uninstall Plugin">' +
                           '<i class="bx bx-trash"></i></button>';
        } else {
            uninstallBtn = '<button type="button" class="btn btn-sm btn-label-secondary" disabled title="Modul Inti Sistem"><i class="bx bx-lock-alt"></i></button>';
        }

        return '<div class="d-flex gap-1 justify-content-center">' + toggleBtn + uninstallBtn + '</div>';
    }

    function initTable() {
        var dt = view.find('#datatable_plugins');
        if (!dt.length || !$.fn.DataTable) {
            showAlert('Plugin DataTable belum tersedia di framework', 'danger');
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        table = dt.DataTable({
            processing: true,
            serverSide: false,
            ajax: {
                url: 'service.php',
                type: 'GET',
                data: function(d) {
                    d.Module = 'Plugin';
                    d.option = 'admin';
                    d.action = 'list';
                },
                dataSrc: function(json) {
                    if (json.stats) {
                        updateStats(json.stats);
                    }
                    return json.data || [];
                }
            },
            columns: [
                {
                    data: null,
                    defaultContent: '',
                    width: '48px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row, meta) {
                        if (meta && typeof meta.row !== 'undefined') {
                            return meta.row + 1;
                        }
                        return '';
                    }
                },
                {
                    data: 'name',
                    render: function(data, _, row) {
                        var dirWarning = !row.dir_exists ? ' <span class="badge bg-label-danger" title="Folder modul tidak ditemukan di disk"><i class="bx bx-error"></i> Missing</span>' : '';
                        var bundleBadge = row.is_bundle ? ' <span class="badge bg-label-info"><i class="bx bx-collection me-1"></i>Bundle</span>' : '';
                        var manualBadge = (row.author && row.author.toLowerCase().indexOf('manual') !== -1) ? ' <span class="badge bg-label-warning"><i class="bx bx-archive me-1"></i>Manual</span>' : '';
                        
                        var modulesInfo = '';
                        if (row.is_bundle && row.modules && row.modules.length > 0) {
                            var badges = $.map(row.modules, function(m) {
                                var mName = typeof m === 'object' ? (m.module_name || m.module || m.name) : m;
                                return '<span class="badge bg-label-secondary me-1 mb-1">' + mName + '</span>';
                            }).join('');
                            modulesInfo = '<div class="mt-1 small d-flex flex-wrap align-items-center"><span class="text-muted me-1 fw-semibold">Cakupan (' + row.modules.length + ' modul):</span> ' + badges + '</div>';
                        } else {
                            modulesInfo = '<small class="text-muted d-block">ID: <code>' + row.plugin_id + '</code> &bull; Modul: <strong>' + row.module_name + '</strong>' +
                                          (row.author ? ' &bull; Oleh: ' + row.author : '') + '</small>';
                        }

                        var authorSmall = row.is_bundle && row.author ? '<small class="text-muted d-block">ID: <code>' + row.plugin_id + '</code> &bull; Oleh: ' + row.author + '</small>' : '';

                        return '<div><span class="plugin-name-title">' + data + '</span> ' +
                               '<span class="badge bg-label-primary">v' + row.version + '</span>' + bundleBadge + manualBadge + dirWarning + '</div>' +
                               authorSmall + modulesInfo;
                    }
                },
                {
                    data: 'target_menu',
                    render: function(data, _, row) {
                        var menuHtml = '<div><i class="bx bx-folder me-1 text-muted"></i>' + (data || '-') + '</div>';
                        var tablesHtml = '';
                        if (row.tables_count > 0) {
                            var tableListStr = (row.tables || []).slice(0, 3).join(', ') + (row.tables_count > 3 ? '...' : '');
                            tablesHtml = '<div class="mt-1"><span class="badge bg-label-info me-1">' + row.tables_count + ' tabel</span>' +
                                         '<small class="text-muted plugin-badge-table" title="' + (row.tables || []).join(', ') + '">' + tableListStr + '</small></div>';
                        } else {
                            tablesHtml = '<div class="mt-1"><span class="badge bg-label-secondary">Tanpa tabel</span></div>';
                        }
                        return menuHtml + tablesHtml;
                    }
                },
                {
                    data: 'installed_at_formatted',
                    render: function(data, _, row) {
                        return '<div><i class="bx bx-calendar me-1 text-muted"></i>' + data + '</div>' +
                               '<small class="text-muted"><i class="bx bx-user me-1"></i>' + (row.installed_by || 'admin') + '</small>';
                    }
                },
                {
                    data: 'status',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-success"><i class="bx bx-check-circle me-1"></i>Aktif</span>'
                            : '<span class="badge bg-label-secondary"><i class="bx bx-pause-circle me-1"></i>Nonaktif</span>';
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(_, __, row) {
                        return actionButtons(row);
                    }
                }
            ],
            order: [[1, 'asc']],
            rowCallback: function(row, data, index) {
                $('td:eq(0)', row).html(index + 1);
                return row;
            },
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            language: {
                emptyTable: 'Belum ada plugin yang terpasang di sistem',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ plugin',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    function reloadTable() {
        if (table) {
            table.ajax.reload(null, false);
        }
    }

    // Modal Helpers
    function showInstallModal() {
        hideModalAlert();
        view.find('.form-install-plugin')[0].reset();
        view.find('.plugin-package-preview').addClass('d-none');
        view.find('.inspect-loading-wrapper').addClass('d-none');
        view.find('.input-plugin-file').val('');
        view.find('.upload-file-name').text('Klik atau seret file .zip kemari');
        view.find('.install-progress-wrapper').addClass('d-none');
        view.find('.btn-submit-install').prop('disabled', false).html('<i class="bx bx-check me-1"></i> Mulai Instalasi');

        if (installModal) {
            installModal.show();
        } else if ($.fn.modal) {
            installModalEl.modal('show');
        }
    }

    function inspectPackage(file) {
        if (!file) return;

        hideModalAlert();
        view.find('.plugin-package-preview').addClass('d-none');
        view.find('.inspect-loading-wrapper').removeClass('d-none');

        var formData = new FormData();
        formData.append('Module', 'Plugin');
        formData.append('option', 'admin');
        formData.append('action', 'inspect');
        formData.append('_csrf_token', csrf());
        formData.append('plugin_zip', file);

        $.ajax({
            url: 'service.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function(resp) {
            view.find('.inspect-loading-wrapper').addClass('d-none');
            if (resp.success) {
                var previewEl = view.find('.plugin-package-preview');
                previewEl.removeClass('d-none');

                var pluginName = resp.plugin_name || resp.plugin_id || 'Plugin Modul';
                previewEl.find('.preview-plugin-name').text(pluginName);

                var metaText = 'v' + (resp.version || '1.0.0') + ' &bull; ' + (resp.tables_count || 0) + ' tabel';
                if (resp.modules_count > 1) {
                    metaText += ' &bull; ' + resp.modules_count + ' modul';
                }
                previewEl.find('.preview-plugin-meta').html(metaText);

                var typeBadgeHtml = '';
                if (resp.type === 'bundle') {
                    typeBadgeHtml = '<span class="badge bg-label-info preview-type-badge"><i class="bx bx-collection me-1"></i>Bundle</span>';
                } else if (resp.is_manual || resp.type === 'manual') {
                    typeBadgeHtml = '<span class="badge bg-label-warning preview-type-badge"><i class="bx bx-archive me-1"></i>Manual ZIP</span>';
                } else {
                    typeBadgeHtml = '<span class="badge bg-label-primary preview-type-badge"><i class="bx bx-cube me-1"></i>Single</span>';
                }
                previewEl.find('.preview-type-badge').replaceWith(typeBadgeHtml);

                // Data status badge pada preview paket
                var hasData = !!resp.has_data;
                var rowsCount = parseInt(resp.data_rows_count, 10) || 0;
                var statusWrapper = previewEl.find('.preview-data-status-wrapper');
                var detailsWrapper = previewEl.find('.preview-details-wrapper');

                if (hasData) {
                    statusWrapper.html('<span class="badge bg-success"><i class="bx bx-data me-1"></i>Paket Memuat Data Baris</span>');
                    detailsWrapper.html('<span class="badge bg-label-success">' + rowsCount.toLocaleString() + ' baris data terdeteksi</span>');
                } else {
                    statusWrapper.html('<span class="badge bg-secondary"><i class="bx bx-cube me-1"></i>Murni Struktur Saja (Tanpa Data)</span>');
                    detailsWrapper.html('<span class="badge bg-label-secondary">Tidak ada data baris</span>');
                }
            } else {
                showModalAlert(resp.msg || 'Gagal menginspeksi file ZIP paket plugin', 'warning');
            }
        }).fail(function(xhr) {
            view.find('.inspect-loading-wrapper').addClass('d-none');
            showModalAlert('Gagal menghubungi server untuk inspeksi paket: ' + (xhr.statusText || 'Error'), 'warning');
        });
    }

    function hideInstallModal() {
        hideModalAlert();
        if (installModal) {
            installModal.hide();
        } else if ($.fn.modal) {
            installModalEl.modal('hide');
        }
    }

    function showStatusModal(pluginId, targetStatus, pluginName) {
        pendingStatusPluginId = pluginId;
        pendingTargetStatus = targetStatus;

        var isActivate = parseInt(targetStatus, 10) === 1;
        var statusAction = isActivate ? 'mengaktifkan' : 'menonaktifkan';
        var escapedName = $('<div>').text(pluginName || pluginId).html();
        var message = 'Apakah Anda yakin ingin ' + statusAction + ' plugin <strong>' + escapedName + '</strong>?';

        var titleEl = view.find('.status-modal-title');
        var submitBtn = view.find('.btn-submit-status-confirm');

        if (isActivate) {
            titleEl.html('<i class="bx bx-check-circle me-2 text-success"></i>Aktifkan Plugin');
            submitBtn.removeClass('btn-warning btn-danger').addClass('btn-success')
                     .html('<i class="bx bx-check me-1"></i> Ya, Aktifkan');
        } else {
            titleEl.html('<i class="bx bx-power-off me-2 text-warning"></i>Nonaktifkan Plugin');
            submitBtn.removeClass('btn-success btn-danger').addClass('btn-warning')
                     .html('<i class="bx bx-power-off me-1"></i> Ya, Nonaktifkan');
        }

        view.find('.status-confirm-message').html(message);

        if (statusModal) {
            statusModal.show();
        } else if ($.fn.modal) {
            statusModalEl.modal('show');
        }
    }

    function hideStatusModal() {
        pendingStatusPluginId = null;
        pendingTargetStatus = null;
        if (statusModal) {
            statusModal.hide();
        } else if ($.fn.modal) {
            statusModalEl.modal('hide');
        }
    }

    function showUninstallModal(pluginId, pluginName, tablesCount) {
        pendingUninstallId = pluginId;
        view.find('.uninstall-plugin-title').text(pluginName);
        view.find('.uninstall-tables-count').text(tablesCount || 0);
        view.find('.check-drop-tables').prop('checked', false);

        if (uninstallModal) {
            uninstallModal.show();
        } else if ($.fn.modal) {
            uninstallModalEl.modal('show');
        }
    }

    function hideUninstallModal() {
        pendingUninstallId = null;
        if (uninstallModal) {
            uninstallModal.hide();
        } else if ($.fn.modal) {
            uninstallModalEl.modal('hide');
        }
    }

    // Events
    root.off('.pluginmanagement');

    root.on('click.pluginmanagement', '.btn-refresh-plugins', function() {
        hideAlert();
        reloadTable();
    });

    root.on('click.pluginmanagement', '.btn-open-install-modal', function() {
        showInstallModal();
    });

    // Dropzone triggers
    root.on('click.pluginmanagement', '.upload-dropzone', function(e) {
        if ($(e.target).is('input[type="file"]')) {
            return;
        }
        view.find('.input-plugin-file').trigger('click');
    });

    if (installModalEl && installModalEl.length) {
        installModalEl.on('hidden.bs.modal', function() {
            hideModalAlert();
        });
    }

    root.on('change.pluginmanagement', '.input-plugin-file', function() {
        hideModalAlert();
        var files = this.files;
        if (files && files.length > 0) {
            var f = files[0];
            view.find('.upload-file-name').html('<strong>' + $('<div>').text(f.name).html() + '</strong> (' + (f.size / 1024).toFixed(1) + ' KB)');
            inspectPackage(f);
        } else {
            view.find('.upload-file-name').text('Klik atau seret file .zip kemari');
            view.find('.plugin-package-preview').addClass('d-none');
        }
    });

    // Drag and drop
    root.on('dragover.pluginmanagement dragenter.pluginmanagement', '.upload-dropzone', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('dragover');
    });

    root.on('dragleave.pluginmanagement drop.pluginmanagement', '.upload-dropzone', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
    });

    root.on('drop.pluginmanagement', '.upload-dropzone', function(e) {
        var dt = e.originalEvent.dataTransfer;
        if (dt && dt.files && dt.files.length) {
            view.find('.input-plugin-file')[0].files = dt.files;
            view.find('.input-plugin-file').trigger('change');
        }
    });

    // Submit Install Plugin
    root.on('click.pluginmanagement', '.btn-submit-install', function() {
        hideModalAlert();
        var fileInput = view.find('.input-plugin-file')[0];
        if (!fileInput.files || fileInput.files.length === 0) {
            showModalAlert('Silahkan pilih file paket plugin (.zip) terlebih dahulu!', 'danger');
            return;
        }

        var file = fileInput.files[0];
        if (!file.name.toLowerCase().endsWith('.zip')) {
            showModalAlert('File harus berformat .zip!', 'danger');
            return;
        }

        var overwrite = view.find('.switch-overwrite').is(':checked') ? 1 : 0;
        var formData = new FormData();
        formData.append('Module', 'Plugin');
        formData.append('option', 'admin');
        formData.append('action', 'install');
        formData.append('_csrf_token', csrf());
        formData.append('overwrite', overwrite);
        formData.append('plugin_zip', file);

        var btn = $(this);
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Menginstal...');
        view.find('.install-progress-wrapper').removeClass('d-none');

        $.ajax({
            url: 'service.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function(resp) {
            btn.prop('disabled', false).html('<i class="bx bx-check me-1"></i> Mulai Instalasi');
            view.find('.install-progress-wrapper').addClass('d-none');

            if (resp.success) {
                hideInstallModal();
                showAlert(resp.msg || 'Plugin berhasil diinstal!', 'success', 5000);
                showToast(resp.msg || 'Plugin berhasil diinstal!', 'success');
                reloadTable();
            } else {
                showModalAlert(resp.msg || 'Gagal menginstal plugin', 'danger');
            }
        }).fail(function(xhr) {
            btn.prop('disabled', false).html('<i class="bx bx-check me-1"></i> Mulai Instalasi');
            view.find('.install-progress-wrapper').addClass('d-none');
            showModalAlert('Terjadi kesalahan koneksi server: ' + (xhr.statusText || 'Error'), 'danger');
        });
    });

    // Toggle Status
    root.on('click.pluginmanagement', '.btn-toggle-status', function() {
        var pluginId = $(this).data('id');
        var targetStatus = $(this).data('status');
        var pluginName = $(this).data('name');
        showStatusModal(pluginId, targetStatus, pluginName);
    });

    root.on('click.pluginmanagement', '.btn-submit-status-confirm', function() {
        if (!pendingStatusPluginId) return;

        var pluginId = pendingStatusPluginId;
        var targetStatus = pendingTargetStatus;
        var btn = $(this);
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Memproses...');

        $.ajax({
            url: 'service.php',
            type: 'POST',
            dataType: 'json',
            data: {
                Module: 'Plugin',
                option: 'admin',
                action: 'toggleStatus',
                _csrf_token: csrf(),
                plugin_id: pluginId,
                status: targetStatus
            }
        }).done(function(resp) {
            btn.prop('disabled', false);
            hideStatusModal();

            if (resp.success) {
                showAlert(resp.msg || 'Status plugin berhasil diubah', 'success', 5000);
                showToast(resp.msg || 'Status plugin berhasil diubah', 'success');
                reloadTable();
            } else {
                showAlert(resp.msg || 'Gagal mengubah status plugin', 'danger');
                showToast(resp.msg || 'Gagal mengubah status plugin', 'danger');
            }
        }).fail(function() {
            btn.prop('disabled', false);
            hideStatusModal();
            showAlert('Gagal menghubungi server untuk mengubah status plugin', 'danger');
            showToast('Gagal menghubungi server untuk mengubah status plugin', 'danger');
        });
    });

    // Open Uninstall Modal
    root.on('click.pluginmanagement', '.btn-open-uninstall-modal', function() {
        var id = $(this).data('id');
        var name = $(this).data('name');
        var tables = $(this).data('tables');
        showUninstallModal(id, name, tables);
    });

    // Confirm Uninstall
    root.on('click.pluginmanagement', '.btn-confirm-uninstall', function() {
        if (!pendingUninstallId) return;

        var dropTables = view.find('.check-drop-tables').is(':checked') ? 1 : 0;
        var btn = $(this);
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Menghapus...');

        $.ajax({
            url: 'service.php',
            type: 'POST',
            dataType: 'json',
            data: {
                Module: 'Plugin',
                option: 'admin',
                action: 'uninstall',
                _csrf_token: csrf(),
                plugin_id: pendingUninstallId,
                drop_tables: dropTables
            }
        }).done(function(resp) {
            btn.prop('disabled', false).html('<i class="bx bx-trash me-1"></i> Hapus & Uninstall Sekarang');
            hideUninstallModal();

            if (resp.success) {
                showAlert(resp.msg || 'Plugin berhasil dicopot', 'success', 5000);
                showToast(resp.msg || 'Plugin berhasil dicopot', 'success');
                reloadTable();
            } else {
                showAlert(resp.msg || 'Gagal mencopot plugin', 'danger');
                showToast(resp.msg || 'Gagal mencopot plugin', 'danger');
            }
        }).fail(function() {
            btn.prop('disabled', false).html('<i class="bx bx-trash me-1"></i> Hapus & Uninstall Sekarang');
            hideUninstallModal();
            showAlert('Gagal menghubungi server untuk uninstall plugin', 'danger');
            showToast('Gagal menghubungi server untuk uninstall plugin', 'danger');
        });
    });

    root.on('click.pluginmanagement', '.alert-plugin-feedback .btn-close', function() {
        hideAlert();
    });

    root.on('click.pluginmanagement', '.modal-install-feedback .btn-close', function() {
        hideModalAlert();
    });

    // Inisialisasi
    initTable();
})();

//# sourceURL=Plugin.js