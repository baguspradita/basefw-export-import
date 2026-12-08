(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var currentRows = [];
    var registryTable = null;

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function methodBadge(method) {
        var map = { GET: 'success', POST: 'primary', PUT: 'warning', PATCH: 'info', DELETE: 'danger' };
        var color = map[method] || 'secondary';
        return '<span class="badge bg-label-' + color + '">' + esc(method) + '</span>';
    }

    function authBadge(auth) {
        if (parseInt(auth, 10) === 1) {
            return '<span class="badge bg-label-primary"><i class="bx bx-lock-alt me-1"></i>API Key Required</span>';
        }
        return '<span class="badge bg-label-success"><i class="bx bx-globe me-1"></i>Public</span>';
    }

    function renderSummary(rows) {
        var protectedCount = 0;
        $.each(rows, function(_, row) {
            if (parseInt(row.auth, 10) === 1) protectedCount++;
        });
        MyApp.$me('.endpoint-count').text(rows.length);
        MyApp.$me('.protected-count').text(protectedCount);
        MyApp.$me('.public-count').text(rows.length - protectedCount);
    }

    function reloadTable() {
        MyApp.ajax(['registry', 'list']).done(function(resp) {
            currentRows = resp.result || [];
            renderSummary(currentRows);
            if (registryTable) {
                registryTable.clear().rows.add(currentRows).draw();
            }
        });
    }

    function initTable() {
        var dt = MyApp.$me('#table_api_registry');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        registryTable = dt.DataTable({
            destroy: true,
            responsive: false,
            scrollX: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[1, 'asc']],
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
                        return '<div class="d-flex align-items-center gap-2 mb-1">' +
                            methodBadge(row.method) +
                            '<code>/' + esc(row.path || '') + '</code>' +
                            '</div>' +
                            '<div class="text-muted small">Modul: <span class="badge bg-label-secondary">' + esc(row.module || '-') + '</span></div>';
                    }
                },
                {
                    data: 'auth',
                    width: '140px',
                    className: 'text-center',
                    render: function(data) {
                        return authBadge(data);
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        return '<div class="fw-semibold">' + esc(row.handler || '-') + '</div>' +
                            '<div class="text-muted small">' + esc(row.file || '-') + '</div>';
                    }
                },
                {
                    data: 'required',
                    render: function(data) {
                        if (!data) {
                            return '<span class="text-muted">-</span>';
                        }
                        var parts = String(data).split(',');
                        return $.map(parts, function(p) {
                            var trimmed = $.trim(p);
                            return trimmed ? '<span class="badge bg-label-secondary me-1">' + esc(trimmed) + '</span>' : '';
                        }).join(' ');
                    }
                },
                {
                    data: 'status',
                    width: '90px',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-success">Aktif</span>'
                            : '<span class="badge bg-label-secondary">Nonaktif</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Belum ada API route yang terdaftar',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ endpoint',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 endpoint',
                infoFiltered: '(disaring dari _MAX_ total endpoint)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    MyApp.$me('.refresh-registry').off('click.apiregistry').on('click.apiregistry', reloadTable);
    MyApp.$me('.search-registry').off('input.apiregistry').on('input.apiregistry', function() {
        if (registryTable) {
            registryTable.search(this.value).draw();
        }
    });

    initTable();
    reloadTable();
})();

//# sourceURL=ApiRegistry.js
