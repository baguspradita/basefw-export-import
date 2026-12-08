(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var modalEl = MyApp.$me('.api-client-modal');
    var modal = new bootstrap.Modal(modalEl[0]);
    var editingId = null;
    var clientTable = null;
    var logTable = null;

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function showKey(resp) {
        if (!resp.api_key) return;
        MyApp.$me('.api-key-value').text(resp.api_key);
        MyApp.$me('.api-key-alert').removeClass('d-none');
    }

    function formData() {
        return {
            id: editingId || '',
            client_name: modalEl.find('[name="client_name"]').val(),
            rate_limit_per_minute: modalEl.find('[name="rate_limit_per_minute"]').val(),
            active: modalEl.find('[name="active"]').is(':checked') ? 1 : 0,
            allowed_ips: modalEl.find('[name="allowed_ips"]').val(),
            allowed_routes: modalEl.find('[name="allowed_routes"]').val()
        };
    }

    function fillForm(item) {
        editingId = item ? item.id : null;
        modalEl.find('[name="client_name"]').val(item ? item.client_name : '');
        modalEl.find('[name="rate_limit_per_minute"]').val(item ? item.rate_limit_per_minute : 60);
        modalEl.find('[name="active"]').prop('checked', item ? parseInt(item.active, 10) === 1 : true);
        modalEl.find('[name="allowed_ips"]').val(item ? item.allowed_ips : '');
        modalEl.find('[name="allowed_routes"]').val(item ? item.allowed_routes : '*');
        modal.show();
    }

    function reloadClients() {
        MyApp.ajax(['client', 'list']).done(function(resp) {
            var rows = resp.result || [];
            if (clientTable) {
                clientTable.clear().rows.add(rows).draw();
            }
        });
    }

    function reloadLogs() {
        MyApp.ajax(['log', 'list']).done(function(resp) {
            var rows = resp.result || [];
            if (logTable) {
                logTable.clear().rows.add(rows).draw();
            }
        });
    }

    function regenerate(item) {
        MyApp.confirm('Regenerate API key untuk ' + item.client_name + '? Key lama langsung tidak berlaku.', function () {
            MyApp.ajax({ option: 'client', action: 'regenerate', data: { id: item.id } }).done(function(resp) {
                if (resp && resp.success) {
                    MyApp.notify(resp.msg || 'API Key berhasil digenerate ulang', 'success', 'Sukses');
                } else if (resp && !resp.success) {
                    MyApp.notify(resp.msg || 'Gagal regenerate API Key', 'danger', 'Gagal');
                }
                showKey(resp);
                reloadClients();
            });
        }, null, 'Regenerate API Key', 'Ya, Regenerate');
    }

    function initClientTable() {
        var dt = MyApp.$me('#table_api_client');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        clientTable = dt.DataTable({
            destroy: true,
            responsive: false,
            scrollX: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[0, 'asc']],
            columns: [
                {
                    data: null,
                    width: '48px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row, meta) {
                        if (meta && typeof meta.row !== 'undefined') {
                            return (meta.settings && meta.settings._iDisplayStart ? meta.settings._iDisplayStart : 0) + meta.row + 1;
                        }
                        return '';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        var status = parseInt(row.active, 10) === 1
                            ? '<span class="badge bg-label-success">Aktif</span>'
                            : '<span class="badge bg-label-secondary">Nonaktif</span>';
                        var prefix = row.api_key_prefix
                            ? '<code>' + esc(row.api_key_prefix) + '...</code>'
                            : '-';
                        return '<div class="fw-semibold">' + esc(row.client_name || '-') + '</div>' +
                            '<div class="text-muted small">' + prefix + '</div>' +
                            '<div class="mt-1">' + status + '</div>';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        return '<div><strong>IP:</strong> ' + esc(row.allowed_ips || '*') + '</div>' +
                            '<div><strong>Routes:</strong> ' + esc(row.allowed_routes || '*') + '</div>' +
                            '<div><strong>Rate:</strong> <span class="badge bg-label-info">' + esc(row.rate_limit_per_minute || 60) + '/menit</span></div>';
                    }
                },
                {
                    data: 'last_used_at',
                    render: function(data) {
                        if (data) {
                            return '<span>' + esc(data) + '</span>';
                        }
                        return '<span class="badge bg-label-secondary">Belum digunakan</span>';
                    }
                },
                {
                    data: null,
                    width: '120px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function() {
                        return '<div class="d-flex gap-1 justify-content-center">' +
                            '<button type="button" class="btn btn-xs btn-primary btn-edit-client" title="Edit client"><i class="bx bx-edit"></i></button>' +
                            '<button type="button" class="btn btn-xs btn-warning btn-regenerate-client" title="Regenerate key"><i class="bx bx-refresh"></i></button>' +
                            '</div>';
                    }
                }
            ],
            language: {
                emptyTable: 'Belum ada API client',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ client',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 client',
                infoFiltered: '(disaring dari _MAX_ total client)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    function initLogTable() {
        var dt = MyApp.$me('#table_api_log');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        logTable = dt.DataTable({
            destroy: true,
            responsive: false,
            scrollX: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[1, 'desc']],
            columns: [
                {
                    data: null,
                    width: '48px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row, meta) {
                        if (meta && typeof meta.row !== 'undefined') {
                            return (meta.settings && meta.settings._iDisplayStart ? meta.settings._iDisplayStart : 0) + meta.row + 1;
                        }
                        return '';
                    }
                },
                {
                    data: 'created_at',
                    render: function(data) {
                        return esc(data || '-');
                    }
                },
                {
                    data: 'client_name',
                    render: function(data) {
                        return '<span class="fw-semibold">' + esc(data || 'Public/Unknown') + '</span>';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        var method = esc(row.http_method || 'GET');
                        return '<div class="d-flex align-items-center gap-1">' +
                            '<span class="badge bg-label-secondary">' + method + '</span> ' +
                            '<code>/' + esc(row.route || '-') + '</code>' +
                            '</div>';
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    render: function(data, type, row) {
                        var code = parseInt(row.http_status, 10);
                        var color = (code >= 200 && code < 300) ? 'success' : 'danger';
                        return '<span class="badge bg-label-' + color + '">' + esc(row.http_status || row.response_status || '-') + '</span>';
                    }
                },
                {
                    data: 'duration_ms',
                    className: 'text-center',
                    render: function(data) {
                        return '<span class="fw-semibold">' + esc(data != null ? data : 0) + '</span> <span class="text-muted small">ms</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Belum ada log API',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ log',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 log',
                infoFiltered: '(disaring dari _MAX_ total log)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    MyApp.$me('#table_api_client').off('click.apiclient', '.btn-edit-client').on('click.apiclient', '.btn-edit-client', function(e) {
        e.stopPropagation();
        if (!clientTable) return;
        var item = clientTable.row($(this).closest('tr')).data();
        if (item) {
            fillForm(item);
        }
    });

    MyApp.$me('#table_api_client').off('click.apiclient', '.btn-regenerate-client').on('click.apiclient', '.btn-regenerate-client', function(e) {
        e.stopPropagation();
        if (!clientTable) return;
        var item = clientTable.row($(this).closest('tr')).data();
        if (item) {
            regenerate(item);
        }
    });

    MyApp.$me('button[data-bs-toggle="tab"], a[data-bs-toggle="tab"]').off('shown.bs.tab.apiclient').on('shown.bs.tab.apiclient', function() {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }
    });

    MyApp.$me('.add-client').off('click.apiclient').on('click.apiclient', function() { fillForm(null); });
    MyApp.$me('.refresh-client').off('click.apiclient').on('click.apiclient', function() { reloadClients(); reloadLogs(); });
    MyApp.$me('.save-client').off('click.apiclient').on('click.apiclient', function() {
        MyApp.ajax({ option: 'client', action: editingId ? 'update' : 'create', data: formData() }).done(function(resp) {
            if (resp.success) {
                showKey(resp);
                modal.hide();
                reloadClients();
            }
        });
    });

    initClientTable();
    initLogTable();
    reloadClients();
    reloadLogs();
})();

//# sourceURL=ApiClient.js