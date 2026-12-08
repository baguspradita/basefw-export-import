// Script ini dijalankan setelah template utama *.html selesai diload.
(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var currentRows = [];
    var lockTable = null;

    function statusBadge(item) {
        var isLocked = parseInt(item.locked, 10) === 1 || item.is_locked === true || parseInt(item.is_locked, 10) === 1;
        var count = item.attempt_count != null ? item.attempt_count : (item.failed_count || 0);
        if (isLocked) {
            return '<span class="badge bg-label-danger">Terkunci</span><div class="attempt-count">' + count + ' gagal</div>';
        }
        return '<span class="badge bg-label-warning">Percobaan</span><div class="attempt-count">' + count + ' gagal</div>';
    }

    function waitText(item) {
        var isLocked = parseInt(item.locked, 10) === 1 || item.is_locked === true || parseInt(item.is_locked, 10) === 1;
        if (!isLocked) {
            return '-';
        }

        var minute = parseInt(item.wait_minutes, 10);
        return (minute > 0 ? minute : 1) + ' menit';
    }

    function renderSummary(rows, config) {
        var locked = 0;
        var warning = 0;

        $.each(rows, function(_, row) {
            var isLocked = parseInt(row.locked, 10) === 1 || row.is_locked === true || parseInt(row.is_locked, 10) === 1;
            if (isLocked) {
                locked++;
            } else {
                warning++;
            }
        });

        MyApp.$me('.locked-count').text(locked);
        MyApp.$me('.warning-count').text(warning);
        MyApp.$me('.max-failed').text(config.max_failed || 3);
        MyApp.$me('.lock-minutes').text(config.lock_minutes || 15);
    }

    function reloadTable() {
        MyApp.ajax(['lock', 'list']).done(function(resp) {
            currentRows = resp.result || [];
            renderSummary(currentRows, resp.config || {});
            if (lockTable) {
                lockTable.clear().rows.add(currentRows).draw();
            }
        });
    }

    function initTable() {
        var dt = MyApp.$me('#table_login_lock');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        lockTable = dt.DataTable({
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
                    data: null,
                    width: '130px',
                    className: 'text-center',
                    render: function(data, type, row) {
                        return statusBadge(row);
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        var ip = row.remote_addr || row.http_client_ip || row.http_x_forwarded_for || '-';
                        var user = row.usernames || row.username || '-';
                        var ua = row.http_user_agent || '-';
                        return '<strong>' + ip + '</strong>' +
                            '<div class="text-muted small">' + user + '</div>' +
                            '<div class="ua-text" title="' + ua + '">' + ua + '</div>';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        var isLocked = parseInt(row.locked, 10) === 1 || row.is_locked === true || parseInt(row.is_locked, 10) === 1;
                        return '<div>Awal: ' + (row.first_failed_at || '-') + '</div>' +
                            '<div>Akhir: ' + (row.last_failed_at || '-') + '</div>' +
                            (isLocked ? '<div class="wait-text">Sisa kunci: ' + waitText(row) + '</div>' : '<div class="text-muted small">Sisa kunci: -</div>');
                    }
                },
                {
                    data: null,
                    width: '100px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        var isLocked = parseInt(row.locked, 10) === 1 || row.is_locked === true || parseInt(row.is_locked, 10) === 1;
                        if (isLocked) {
                            return '<button type="button" class="btn btn-xs btn-label-danger btn-reset-lock" title="Reset lock login"><i class="bx bx-lock-open me-1"></i>Reset</button>';
                        }
                        return '<span class="text-muted small">-</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Tidak ada lock login aktif',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                infoFiltered: '(disaring dari _MAX_ total data)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    MyApp.$me('.refresh-lock').off('click.loginlock').on('click.loginlock', function() {
        reloadTable();
    });

    MyApp.$me('.clear-expired-lock').off('click.loginlock').on('click.loginlock', function() {
        MyApp.confirm('Bersihkan log gagal login yang sudah expired?', function () {
            MyApp.ajax(['lock', 'clearExpired']).done(function(resp) {
                if (resp.success) {
                    MyApp.notify(resp.msg || 'Log expired berhasil dibersihkan', 'success', 'Sukses');
                    reloadTable();
                } else {
                    MyApp.notify(resp.msg || 'Gagal membersihkan log expired', 'danger', 'Gagal');
                }
            });
        }, null, 'Bersihkan Log Expired', 'Ya, Bersihkan');
    });

    MyApp.$me('#table_login_lock')
        .off('click.loginlock')
        .on('click.loginlock', '.btn-reset-lock', function(e) {
            e.stopPropagation();
            if (!lockTable) return;
            var item = lockTable.row($(this).closest('tr')).data();
            if (!item) return;
            var identity = item.remote_addr || item.http_client_ip || item.http_x_forwarded_for || 'IP ini';
            MyApp.confirm('Reset lock login untuk ' + identity + '?', function () {
                MyApp.ajax({
                    option: 'lock',
                    action: 'reset',
                    data: item
                }).done(function(resp) {
                    if (resp.success) {
                        MyApp.notify(resp.msg || 'Lock login berhasil direset', 'success', 'Sukses');
                        reloadTable();
                    } else {
                        MyApp.notify(resp.msg || 'Gagal mereset lock login', 'danger', 'Gagal');
                    }
                });
            }, null, 'Reset Lock Login', 'Ya, Reset');
        });

    MyApp.$me('.search-lock').off('input.loginlock').on('input.loginlock', function() {
        if (lockTable) {
            lockTable.search(this.value).draw();
        }
    });

    initTable();
    reloadTable();
})();

//# sourceURL=LoginLock.js
