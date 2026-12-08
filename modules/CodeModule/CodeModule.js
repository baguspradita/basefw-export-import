// Script ini akan dijalankan setelah template utama *.html selesai di load
(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');
    MyApp.$me('.overlay').hide();

    var modulesTable = null;
    var actionsTable = null;
    var currentModuleId = null;
    var currentModuleName = '';
    var moduleModalMode = 'add';
    var actionModalMode = 'add';

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function showModal(selector) {
        var el = document.querySelector(selector);
        if (window.bootstrap && window.bootstrap.Modal && el) {
            window.bootstrap.Modal.getOrCreateInstance(el).show();
            return;
        }
        $(selector).modal('show');
    }

    function hideModal(selector) {
        var el = document.querySelector(selector);
        if (window.bootstrap && window.bootstrap.Modal && el) {
            window.bootstrap.Modal.getOrCreateInstance(el).hide();
            return;
        }
        $(selector).modal('hide');
    }

    function reloadModules() {
        MyApp.$me('.overlay').show();
        MyApp.ajax(['module', 'list']).done(function(resp) {
            var rows = resp.result || [];
            if (modulesTable) {
                modulesTable.clear().rows.add(rows).draw();
                // If currentModuleId still exists, re-highlight row
                if (currentModuleId) {
                    modulesTable.rows().every(function() {
                        var d = this.data();
                        if (d && d.module_id === currentModuleId) {
                            $(this.node()).addClass('table-primary selected');
                        }
                    });
                }
            }
        }).always(function() {
            MyApp.$me('.overlay').hide();
        });
    }

    function loadActions(moduleId) {
        if (!moduleId) {
            if (actionsTable) {
                actionsTable.clear().draw();
            }
            return;
        }

        MyApp.$me('.overlay').show();
        MyApp.ajax(['action', 'list', moduleId]).done(function(resp) {
            var rows = resp.result || [];
            if (actionsTable) {
                actionsTable.clear().rows.add(rows).draw();
            }
        }).always(function() {
            MyApp.$me('.overlay').hide();
        });
    }

    function initModulesTable() {
        var dt = MyApp.$me('#table_modules');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        modulesTable = dt.DataTable({
            destroy: true,
            responsive: false,
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[2, 'asc']],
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
                    data: null,
                    width: '70px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function() {
                        return '<button type="button" class="btn btn-xs btn-primary btn-edit-module" title="Edit Modul"><i class="bx bx-edit"></i></button>';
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
                    data: 'menu',
                    defaultContent: '-',
                    render: function(data) {
                        return data ? '<span class="badge bg-label-info">' + esc(data) + '</span>' : '<span class="text-muted">-</span>';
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
                    data: 'active',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-success">Aktif</span>'
                            : '<span class="badge bg-label-secondary">Nonaktif</span>';
                    }
                },
                {
                    data: 'onmenu',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-primary">Ya</span>'
                            : '<span class="badge bg-label-secondary">Tidak</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Belum ada data modul',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ modul',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 modul',
                infoFiltered: '(disaring dari _MAX_ total modul)',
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

        // Row click event: highlight active row and load actions
        dt.find('tbody').on('click', 'tr', function(e) {
            if ($(e.target).closest('.btn-edit-module').length > 0) {
                return;
            }

            var rowData = modulesTable.row(this).data();
            if (!rowData) {
                return;
            }

            dt.find('tbody tr').removeClass('table-primary selected');
            $(this).addClass('table-primary selected');

            currentModuleId = rowData.module_id;
            currentModuleName = rowData.name || rowData.module;

            MyApp.$me('.card-title-action').text('Aksi untuk Modul: ' + currentModuleName);
            MyApp.$me('.card-subtitle-action').text('Kelola daftar aksi untuk modul ' + currentModuleName + ' (' + currentModuleId + ')');

            loadActions(currentModuleId);
        });
    }

    function initActionsTable() {
        var dt = MyApp.$me('#table_actions');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        actionsTable = dt.DataTable({
            destroy: true,
            responsive: false,
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[2, 'asc']],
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
                    data: null,
                    width: '70px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function() {
                        return '<button type="button" class="btn btn-xs btn-primary btn-edit-action" title="Edit Aksi"><i class="bx bx-edit"></i></button>';
                    }
                },
                {
                    data: 'action_id',
                    render: function(data) {
                        return '<span class="fw-semibold">' + esc(data || '-') + '</span>';
                    }
                },
                {
                    data: 'option',
                    render: function(data) {
                        return '<code>' + esc(data || '-') + '</code>';
                    }
                },
                {
                    data: 'action',
                    render: function(data) {
                        return '<code>' + esc(data || '-') + '</code>';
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
                    data: 'log',
                    className: 'text-center',
                    render: function(data) {
                        return parseInt(data, 10) === 1
                            ? '<span class="badge bg-label-success">Ya</span>'
                            : '<span class="badge bg-label-secondary">Tidak</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Klik salah satu module untuk menampilkan dan mengelola daftar action',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ aksi',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 aksi',
                infoFiltered: '(disaring dari _MAX_ total aksi)',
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
    }

    // Modal Modul Handlers
    MyApp.$me('.btn-add-module').on('click', function(e) {
        e.preventDefault();
        moduleModalMode = 'add';
        MyApp.$me('#form_code_module')[0].reset();
        MyApp.$me('#modal_code_module_title').text('Tambah Modul');
        MyApp.$me('#module_id_input').prop('readonly', false);
        MyApp.$me('#module_active_input').prop('checked', true);
        MyApp.$me('#module_onmenu_input').prop('checked', true);
        showModal('#modal_code_module');
    });

    MyApp.$me('#table_modules').on('click', '.btn-edit-module', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var row = $(this).closest('tr');
        var item = modulesTable.row(row).data();
        if (!item) return;

        moduleModalMode = 'edit';
        MyApp.$me('#modal_code_module_title').text('Edit Modul: ' + item.module_id);
        MyApp.$me('#module_id_input').val(item.module_id).prop('readonly', true);
        MyApp.$me('#module_class_input').val(item.module || '');
        MyApp.$me('#module_name_input').val(item.name || '');
        MyApp.$me('#module_desc_input').val(item.description || '');
        MyApp.$me('#module_menu_input').val(item.menu || '');
        MyApp.$me('#module_icon_input').val(item.icon || '');
        MyApp.$me('#module_iconcls_input').val(item.iconcls || '');
        MyApp.$me('#module_active_input').prop('checked', parseInt(item.active, 10) === 1);
        MyApp.$me('#module_onmenu_input').prop('checked', parseInt(item.onmenu, 10) === 1);
        showModal('#modal_code_module');
    });

    MyApp.$me('#form_code_module').on('submit', function(e) {
        e.preventDefault();
        var moduleId = $.trim(MyApp.$me('#module_id_input').val());
        var moduleClass = $.trim(MyApp.$me('#module_class_input').val());

        if (!/^[a-z-]+$/.test(moduleId)) {
            MyApp.notify('Module ID harus lowercase, pemisah tanda strip (-)', 'warning', 'Peringatan');
            MyApp.$me('#module_id_input').focus();
            return;
        }

        if (!/^[a-zA-Z]+$/.test(moduleClass)) {
            MyApp.notify('Nama Module hanya huruf saja (a-zA-Z) dengan CamelCase', 'warning', 'Peringatan');
            MyApp.$me('#module_class_input').focus();
            return;
        }

        var formData = {
            module_id: moduleId,
            module: moduleClass,
            name: $.trim(MyApp.$me('#module_name_input').val()),
            description: $.trim(MyApp.$me('#module_desc_input').val()),
            menu: $.trim(MyApp.$me('#module_menu_input').val()),
            icon: $.trim(MyApp.$me('#module_icon_input').val()),
            iconcls: $.trim(MyApp.$me('#module_iconcls_input').val()),
            active: MyApp.$me('#module_active_input').is(':checked') ? 1 : 0,
            onmenu: MyApp.$me('#module_onmenu_input').is(':checked') ? 1 : 0
        };

        var ajaxParam = moduleModalMode === 'add'
            ? { option: 'insert', action: 'module', data: formData }
            : { option: 'module', action: 'edit', data: formData };

        MyApp.ajax(ajaxParam).done(function(resp) {
            if (resp.success) {
                MyApp.notify(resp.msg || 'Modul berhasil disimpan', 'success', 'Sukses');
                hideModal('#modal_code_module');
                reloadModules();
            }
        });
    });

    // Modal Action Handlers
    MyApp.$me('.btn-add-action').on('click', function(e) {
        e.preventDefault();
        if (!currentModuleId) {
            MyApp.notify('Pilih salah satu module terlebih dahulu!', 'warning', 'Peringatan');
            return;
        }

        actionModalMode = 'add';
        MyApp.$me('#form_code_action')[0].reset();
        MyApp.$me('#modal_code_action_title').text('Tambah Aksi (' + currentModuleName + ')');
        MyApp.$me('#action_module_id_input').val(currentModuleId);
        MyApp.$me('#action_id_input').val('').prop('readonly', false);
        MyApp.$me('#action_option_input').val('');
        MyApp.$me('#action_method_input').val('');
        MyApp.$me('#action_desc_input').val('');
        MyApp.$me('#action_log_input').prop('checked', true);
        showModal('#modal_code_action');
    });

    MyApp.$me('#table_actions').on('click', '.btn-edit-action', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var row = $(this).closest('tr');
        var item = actionsTable.row(row).data();
        if (!item) return;

        actionModalMode = 'edit';
        MyApp.$me('#modal_code_action_title').text('Edit Aksi: ' + item.action_id);
        MyApp.$me('#action_module_id_input').val(item.module_id);
        MyApp.$me('#action_id_input').val(item.action_id).prop('readonly', true);
        MyApp.$me('#action_option_input').val(item.option || '');
        MyApp.$me('#action_method_input').val(item.action || '');
        MyApp.$me('#action_desc_input').val(item.description || '');
        MyApp.$me('#action_log_input').prop('checked', parseInt(item.log, 10) === 1);
        showModal('#modal_code_action');
    });

    MyApp.$me('#form_code_action').on('submit', function(e) {
        e.preventDefault();
        var actionId = $.trim(MyApp.$me('#action_id_input').val());

        if (!/^[a-zA-Z_]+$/.test(actionId)) {
            MyApp.notify('Action ID harus huruf abjad dengan pemisah underscore (_)', 'warning', 'Peringatan');
            MyApp.$me('#action_id_input').focus();
            return;
        }

        var formData = {
            module_id: MyApp.$me('#action_module_id_input').val(),
            action_id: actionId,
            option: $.trim(MyApp.$me('#action_option_input').val()),
            action: $.trim(MyApp.$me('#action_method_input').val()),
            description: $.trim(MyApp.$me('#action_desc_input').val()),
            log: MyApp.$me('#action_log_input').is(':checked') ? 1 : 0
        };

        var ajaxParam = actionModalMode === 'add'
            ? { option: 'insert', action: 'action', data: formData }
            : { option: 'action', action: 'edit', data: formData };

        MyApp.ajax(ajaxParam).done(function(resp) {
            if (resp.success) {
                MyApp.notify(resp.msg || 'Aksi berhasil disimpan', 'success', 'Sukses');
                hideModal('#modal_code_action');
                if (currentModuleId) {
                    loadActions(currentModuleId);
                }
            }
        });
    });

    // Toolbar Search & Refresh Handlers
    MyApp.$me('.search-module').off('keyup input').on('keyup input', function() {
        if (modulesTable) {
            modulesTable.search(this.value).draw();
        }
    });

    MyApp.$me('.search-action').off('keyup input').on('keyup input', function() {
        if (actionsTable) {
            actionsTable.search(this.value).draw();
        }
    });

    MyApp.$me('.btn-refresh-modules').on('click', function(e) {
        e.preventDefault();
        reloadModules();
    });

    MyApp.$me('.btn-refresh-actions').on('click', function(e) {
        e.preventDefault();
        if (currentModuleId) {
            loadActions(currentModuleId);
        }
    });

    // Handle sidebar layout change
    $('.sidebar-toggle, .layout-menu-toggle').on('click', function() {
        setTimeout(function() {
            if (modulesTable) modulesTable.columns.adjust();
            if (actionsTable) actionsTable.columns.adjust();
        }, 300);
    });

    // Initialize tables and load initial data
    initModulesTable();
    initActionsTable();
    reloadModules();
})();

//# sourceURL=CodeModule.js
