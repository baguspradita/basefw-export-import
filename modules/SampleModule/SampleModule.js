// Script ini akan dijalankan setelah template utama *.html selesai di load
(function() {
    MyApp.renderMainTpl();

    var sampleTable = null;

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function initSampleTable() {
        var dt = MyApp.$me('#table_sample_modules');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        sampleTable = dt.DataTable({
            destroy: true,
            responsive: false,
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[1, 'asc']],
            dom: "<'row px-3 py-2 align-items-center'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-md-end'>>" +
                 "<'table-responsive text-nowrap't>" +
                 "<'row px-3 py-3 align-items-center'<'col-sm-12 col-md-6 text-center text-md-start mb-2 mb-md-0'i><'col-sm-12 col-md-6 d-flex justify-content-center justify-content-md-end'p>>",
            columns: [
                {
                    data: null,
                    width: '40px',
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
                    data: 'module_id',
                    render: function(data) {
                        return '<span class="fw-semibold">' + esc(data || '-') + '</span>';
                    }
                },
                {
                    data: 'module',
                    render: function(data) {
                        return '<code>' + esc(data || '-') + '</code>';
                    }
                },
                {
                    data: 'name',
                    render: function(data) {
                        return esc(data || '-');
                    }
                },
                {
                    data: 'description',
                    defaultContent: '-',
                    render: function(data) {
                        return esc(data || '-');
                    }
                },
                {
                    data: 'menu',
                    defaultContent: '-',
                    render: function(data) {
                        return data ? '<span class="badge bg-label-info">' + esc(data) + '</span>' : '<span class="text-muted">-</span>';
                    }
                },
                {
                    data: 'active',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-success">Aktif</span>'
                            : '<span class="badge bg-label-secondary">Nonaktif</span>';
                    }
                },
                {
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function() {
                        return '<button type="button" class="btn btn-xs btn-label-primary btn-demo-window" title="Buka Window Demo"><i class="bx bx-window-open me-1"></i>Demo</button>';
                    }
                }
            ],
            language: {
                emptyTable: 'Tidak ada data',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                infoFiltered: '(disaring dari _MAX_ total data)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            },
            initComplete: function () {
                var $wrapper = $(this).closest('.dataTables_wrapper');
                $wrapper.find('.dataTables_length select').addClass('form-select form-select-sm d-inline-block w-auto');
                $wrapper.find('.dataTables_length label').addClass('d-inline-flex align-items-center gap-2 mb-0 text-muted');
            },
            drawCallback: function () {
                var $wrapper = $(this).closest('.dataTables_wrapper');
                var $paginate = $wrapper.find('.dataTables_paginate');
                $paginate.find('ul.pagination').addClass('pagination-sm justify-content-center justify-content-md-end mb-0');
                $paginate.find('li').addClass('page-item');
                $paginate.find('li > a').addClass('page-link d-inline-flex align-items-center justify-content-center');
            }
        });

        // Row Demo Window button
        dt.on('click', '.btn-demo-window', function(e) {
            e.preventDefault();
            var row = $(this).closest('tr');
            var rowData = sampleTable.row(row).data();
            var data = {
                konten: 'Data module ' + (rowData ? (rowData.name || rowData.module) : '') + ' dikirim dari SampleModule'
            };
            MyApp.openModuleWindow('sample-window', data);
        });
    }

    function reloadSampleData() {
        MyApp.$me('.overlay').show();
        MyApp.ajax(['sample', 'list']).done(function(resp) {
            var rows = resp.result || [];
            if (sampleTable) {
                sampleTable.clear().rows.add(rows).draw();
            }
        }).always(function() {
            MyApp.$me('.overlay').hide();
        });
    }

    // Toolbar Search & Refresh Handlers
    MyApp.$me('.search-sample').off('keyup input').on('keyup input', function () {
        if (sampleTable) {
            sampleTable.search(this.value).draw();
        }
    });

    MyApp.$me('.btn-reload-sample').off('click').on('click', function (e) {
        if (e && e.preventDefault) e.preventDefault();
        reloadSampleData();
    });

    initSampleTable();
    reloadSampleData();

    MyApp.$me.listModules = [];
    MyApp.$me.listActions = [];

    // kedepan fungsi ini dimasukkan ke data module, sebagai master
    MyApp.ajax(['PUBLIC', 'moduleList']).done(function(resp) {
        if (resp.success) {
            MyApp.$me.listModules = resp.result;
            // build option untuk combo modules
            var cbMaster = $('.cb-modules');
            // clear combo modules dulu
            cbMaster.html('');
            var data = resp.result;
            for (var i = 0; i < data.length; i++) {
                cbMaster.append('<option value="' + data[i].module_id + '">' +
                    data[i].module + '</option>');
            }

            // load semua actions
            MyApp.ajax(['PUBLIC', 'actionList']).done(function(resp) {
                if (resp.success) {
                    MyApp.$me.listActions = resp.result;
                    // trigger onchange list combo Master pertama kali
                    cbMaster.trigger('change');
                }
            });

            // event on select/change combo master
            cbMaster.on('change', function() {
                var cbDetail = $('.cb-actions');
                cbDetail.html('');
                var dataAct = MyApp.$me.listActions;
                var modSelected = $(this).val();
                for (var i = 0; i < dataAct.length; i++) {
                    if (dataAct[i].module_id === modSelected) {
                        cbDetail.append('<option value="' + dataAct[i].action_id + '">' +
                        dataAct[i].action_id + '</option>');
                    }
                }
            });

        }
    });

    MyApp.$me('.btnModal').on('click', function(){
        var data = {};
        data.konten = 'Data ini dikirim dari SampleModule';
        MyApp.openModuleWindow('sample-window', data);
    });

    // Handle sidebar layout change
    $('.sidebar-toggle, .layout-menu-toggle').on('click', function() {
        setTimeout(function() {
            if (sampleTable) sampleTable.columns.adjust();
        }, 300);
    });
})();

//# sourceURL=SampleModule.js
