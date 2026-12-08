(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var root = MyApp.$me();
    var view = root.find('.database-backup-view');
    var modalEl = view.find('.backup-modal');
    var modal = null;
    var tableListLoaded = false;
    var table = null;

    if (window.bootstrap && bootstrap.Modal && modalEl.length) {
        modal = new bootstrap.Modal(modalEl[0]);
    }

    function showModal() {
        if (modal) {
            modal.show();
        } else if ($.fn.modal) {
            modalEl.modal('show');
        } else {
            modalEl.addClass('show').show().attr('aria-modal', 'true').removeAttr('aria-hidden');
            $('body').addClass('modal-open');
        }
    }

    function hideModal() {
        if (modal) {
            modal.hide();
        } else if ($.fn.modal) {
            modalEl.modal('hide');
        } else {
            modalEl.removeClass('show').hide().attr('aria-hidden', 'true').removeAttr('aria-modal');
            $('body').removeClass('modal-open');
        }
    }

    function csrf() {
        return $('meta[name="csrf-token"]').attr('content') || MyApp.csrfToken || '';
    }

    function showStatus(message, type) {
        var alertType = type || 'info';
        view.find('.backup-status')
            .removeClass('d-none alert-info alert-success alert-danger alert-warning')
            .addClass('alert-' + alertType)
            .text(message);
    }

    function hideStatus() {
        view.find('.backup-status').addClass('d-none').text('');
    }

    function postAction(action, data) {
        return $.ajax({
            url: 'service.php',
            type: 'POST',
            dataType: 'json',
            data: $.extend({ Module: MyApp.curMod, option: 'backup', action: action, _csrf_token: csrf() }, data || {})
        });
    }

    function reloadTable() {
        if (table) {
            table.ajax.reload(null, false);
        }
    }

    function actionButtons(item) {
        return '<div class="d-flex gap-1 justify-content-center">' +
            '<button type="button" class="btn btn-sm btn-label-primary download-backup" data-id="' + item.id + '" title="Download"><i class="bx bx-download"></i></button>' +
            '<button type="button" class="btn btn-sm btn-label-danger delete-backup" data-id="' + item.id + '" title="Hapus"><i class="bx bx-trash"></i></button>' +
            '</div>';
    }

    function initTable() {
        var dt = view.find('#datatable_backup_database');
        if (!dt.length || !$.fn.DataTable) {
            showStatus('Plugin DataTable belum tersedia untuk module Backup Database', 'danger');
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
                    d.Module = MyApp.curMod;
                    d.option = 'backup';
                    d.action = 'list';
                }
            },
            columns: [
                { data: null, width: '46px', render: function(_, __, ___, meta) { return meta.row + 1; } },
                { data: 'created_label' },
                { data: 'file_name', render: function(data, type, row) { return '<div class="fw-semibold">' + data + '</div><small class="text-muted">' + row.backup_type + ' / ' + row.table_count + ' table</small>'; } },
                { data: 'file_size_label', width: '90px' },
                { data: null, render: function(_, __, row) { return '<div>' + (row.description || '-') + '</div><small class="text-muted">User: ' + (row.user_created || '-') + '</small>'; } },
                { data: null, orderable: false, searchable: false, width: '92px', render: function(_, __, row) { return actionButtons(row); } }
            ],
            order: [],
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            language: { emptyTable: 'Belum ada file backup', search: 'Cari:', lengthMenu: 'Tampilkan _MENU_', info: 'Ditampilkan _START_ - _END_ dari _TOTAL_' }
        });
    }

    function loadTables() {
        if (tableListLoaded) {
            showModal();
            return;
        }
        view.find('.table-check-list').html('<div class="backup-empty">Memuat daftar table...</div>');
        MyApp.ajax(['table', 'list']).done(function(resp) {
            var rows = resp.result || [];
            var html = '';
            $.each(rows, function(_, row) {
                html += '<label class="table-check-item"><input class="form-check-input" type="checkbox" value="' + row.table_name + '"><span>' + row.table_name + '</span></label>';
            });
            view.find('.table-check-list').html(html || '<div class="backup-empty">Tidak ada table</div>');
            tableListLoaded = true;
            showModal();
        });
    }

    function runBackup(type, tables, description) {
        showStatus('Backup sedang diproses. Mohon tunggu...', 'info');
        postAction('run', { backup_type: type, tables: tables || [], description: description || '' }).done(function(resp) {
            if (resp.success) {
                showStatus(resp.msg + ' (' + resp.file_name + ', ' + resp.file_size + ')', 'success');
                reloadTable();
                hideModal();
            } else {
                showStatus(resp.msg || 'Backup gagal diproses', 'danger');
            }
        }).fail(function(xhr) {
            showStatus('Backup gagal diproses. Cek response/server log.', 'danger');
            console.log(xhr.responseText);
        });
    }

    function submitDownload(id) {
        var form = $('<form method="post" action="service.php"></form>');
        form.append('<input type="hidden" name="Module" value="' + MyApp.curMod + '">');
        form.append('<input type="hidden" name="option" value="backup">');
        form.append('<input type="hidden" name="action" value="download">');
        form.append('<input type="hidden" name="id" value="' + id + '">');
        form.append('<input type="hidden" name="_csrf_token" value="' + csrf() + '">');
        $('body').append(form);
        form.trigger('submit');
        setTimeout(function() { form.remove(); }, 1000);
    }

    root.off('.databasebackup');
    root.on('click.databasebackup', '.run-full-backup', function() {
        var description = prompt('Keterangan backup full:', 'Full backup database');
        if (description === null) return;
        runBackup('full', [], description);
    });
    root.on('click.databasebackup', '.run-custom-backup', loadTables);
    root.on('click.databasebackup', '.select-all-table', function() { view.find('.table-check-list input[type="checkbox"]').prop('checked', true); });
    root.on('click.databasebackup', '.clear-table', function() { view.find('.table-check-list input[type="checkbox"]').prop('checked', false); });
    root.on('click.databasebackup', '.process-custom-backup', function() {
        var tables = [];
        view.find('.table-check-list input:checked').each(function() { tables.push(this.value); });
        if (!tables.length) {
            MyApp.notify('Pilih minimal satu table', 'warning', 'Peringatan');
            return;
        }
        runBackup('custom', tables, view.find('.backup-description').val());
    });
    root.on('click.databasebackup', '.download-backup', function() { submitDownload($(this).data('id')); });
    root.on('click.databasebackup', '.delete-backup', function() {
        var id = $(this).data('id');
        MyApp.confirm('Hapus file backup ini?', function () {
            postAction('delete', { id: id }).done(function(resp) {
                showStatus(resp.msg || 'File backup dihapus', resp.success ? 'success' : 'danger');
                MyApp.notify(resp.msg || 'File backup dihapus', resp.success ? 'success' : 'danger', resp.success ? 'Sukses' : 'Gagal');
                reloadTable();
            });
        }, null, 'Hapus Backup', 'Ya, Hapus');
    });
    root.on('click.databasebackup', '.clean-backup', function() {
        MyApp.confirm('Hapus semua file dan riwayat backup database?', function () {
            postAction('clean').done(function(resp) {
                showStatus(resp.msg || 'Backup dibersihkan', resp.success ? 'success' : 'danger');
                MyApp.notify(resp.msg || 'Backup dibersihkan', resp.success ? 'success' : 'danger', resp.success ? 'Sukses' : 'Gagal');
                reloadTable();
            });
        }, null, 'Bersihkan Backup', 'Ya, Bersihkan');
    });
    root.on('click.databasebackup', '.refresh-backup', function() { hideStatus(); reloadTable(); });
    root.on('click.databasebackup', '.backup-modal [data-bs-dismiss="modal"], .backup-modal .btn-close', hideModal);

    initTable();
})();

//# sourceURL=DatabaseBackup.js
