// Script ini akan dijalankan setelah template utama *.html selesai di-load
(function() {
    MyApp.renderMainTpl();
    MyApp.$me.nomor = 0;
    MyApp.$me.index = 0;
    MyApp.$me.dataRow = [];
    MyApp.$me.draw = 0;
    MyApp.$me.aksi = 'add';
    var root = MyApp.$me();
    var idForm = root.find('#form_input');
    var enableExport = 'true' === 'true';
    var exportColumns = [{ title: 'Nama Setting', field: 'nama_setting' },{ title: 'Nilai Setting', field: 'nilai_setting' },{ title: 'Keterangan', field: 'keterangan' },{ title: 'Tanggal Input', field: 'Tanggal_Input' },{ title: 'Tanggal Updata', field: 'Tanggal_Updata' }];

    var exportFileName = function(ext) {
        return MyApp.curMod + '-' + new Date().format('yyyymmdd-HHMMss') + '.' + ext;
    };

    var buildSeparatedValue = function(rows) {
        var escapeCell = function(value) {
            value = value == null ? '' : String(value);
            value = value.replace(/"/g, '""');
            return '"' + value + '"';
        };
        var lines = [
            exportColumns.map(function(col) {
                return escapeCell(col.title);
            }).join('\t')
        ];
        $.each(rows, function(_, row) {
            lines.push(exportColumns.map(function(col) {
                return escapeCell(row[col.field]);
            }).join('\t'));
        });
        return lines.join('\n');
    };

    var downloadText = function(filename, content, type) {
        var blob = new Blob([content], { type: type });
        var url = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    };

    var loadPrintRows = function(callback) {
        MyApp.ajax({
            option: 'admin',
            action: 'listPrint'
        }).done(function(resp) {
            if (resp.success) {
                callback(resp.result || []);
            }
        });
    };

    var exportData = function(type) {
        if (type === 'pdf') {
            window.open('service.php?Module=' + encodeURIComponent(MyApp.curMod) + '&option=admin&action=pdf', '_blank');
            return;
        }
        if (type === 'print') {
            print_hal();
            return;
        }
        loadPrintRows(function(rows) {
            var content = buildSeparatedValue(rows);
            if (type === 'copy' && navigator.clipboard) {
                navigator.clipboard.writeText(content);
                MyApp.notify('Data berhasil disalin', 'success', 'Sukses');
                return;
            }
            downloadText(exportFileName('xls'), content, 'application/vnd.ms-excel;charset=utf-8');
        });
    };

    var initTable = function() {
        MyApp.$me.selectorTable = root.find('#datatable_fixed_column').DataTable({
        serverSide: true,
        processing: true,
        destroy: true,
        lengthMenu: [
            [10, 20, 25, 50, -1],
            ['10', '20', '25', '50', 'Semua']
        ],
        pageLength: 20,
        bInfo: true,
        ajax: {
            url: 'service.php',
            method: 'POST',
            data: {
                Module: MyApp.curMod,
                option: 'admin',
                action: 'list',
                draw: function() {
                    MyApp.$me.draw++;
                    return MyApp.$me.draw;
                }
            }
        },
        columns: [{
                data: 'nama_setting',
                width: 5
            },
            {
                data: function(val) {
                    MyApp.$me.dataRow[MyApp.$me.index] = val;
                    var btn = "<button type='button' class='btn btn-xs btn-primary btUpdate' data-index='" + MyApp.$me.index + "' title='Update data' data-bs-toggle='tooltip'><i class='bx bx-edit'></i></button> " +
                        "<button type='button' class='btn btn-xs btn-danger btHapus' data-index='" + MyApp.$me.index + "' title='Hapus Data' data-bs-toggle='tooltip'>" +
                        "<i class='bx bx-trash'></i></button>";
                    MyApp.$me.index++;
                    return btn;
                },
                width: '8%'
            },
            {"data": "nama_setting"},{"data": "nilai_setting"},{"data": "keterangan"},{"data": "Tanggal_Input"},{"data": "Tanggal_Updata"},
        ],
        dom: "<'row mb-3'<'col-sm-6'l><'col-sm-6'f>>rtip",
        preDrawCallback: function() {
            MyApp.$me.index = 0;
            MyApp.$me.dataRow = [];
        },
        rowCallback: function(row, data, index) {
            $('td:eq(0)', row).html(index + 1);
            return row;
        },
        drawCallback: function() {
            root.find('[data-bs-toggle="tooltip"]').each(function() {
                if (window.bootstrap && window.bootstrap.Tooltip) {
                    window.bootstrap.Tooltip.getOrCreateInstance(this);
                }
            });
        },
        initComplete: function() {
            var cariField = root.find('input[type=search]');
            cariField.addClass('form-control');
            cariField.attr('placeholder', 'Cari Data');

            root.find('.dataTables_length label').addClass('d-inline-flex align-items-center gap-2 mb-0');
            root.find('.dataTables_length select')
                .addClass('form-select form-select-sm')
                .css({
                    width: 'auto',
                    minWidth: '82px',
                    display: 'inline-block',
                    color: '#566a7f',
                    backgroundColor: '#fff'
                });

            root.find('.dataTables_filter label').contents().filter(function() {
                return this.nodeType == 3;
            }).each(function() {
                this.textContent = this.textContent.replace('Search:', '');
            });

            var exportButton = '<div class="dropdown dt-export-menu">' +
                '<button class="btn btn-sm buttons-collection btn-label-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">' +
                '<span class="d-flex align-items-center gap-2">' +
                '<i class="icon-base bx bx-export me-sm-1"></i>' +
                '<span class="d-none d-sm-inline-block">Export</span>' +
                '</span>' +
                '</button>' +
                '<div class="dropdown-menu dropdown-menu-end">' +
                '<button data-export="copy" type="button" class="dropdown-item btExport"><i class="bx bx-copy me-2"></i>Copy</button>' +
                '<button data-export="excel" type="button" class="dropdown-item btExport"><i class="bx bx-spreadsheet me-2"></i>Excel</button>' +
                '<button data-export="pdf" type="button" class="dropdown-item btExport"><i class="bx bxs-file-pdf me-2"></i>PDF</button>' +
                '<button data-export="print" type="button" class="dropdown-item btExport"><i class="bx bx-printer me-2"></i>Print</button>' +
                '</div>' +
                '</div>';

            var button = '<div class="dt-toolbar-actions">' +
                '<button data-aksi="refresh" type="button" class="btn btn-sm btn-label-secondary btTop">' +
                '<i class="bx bx-refresh"></i> <span> Refresh</span>' +
                '</button>' +
                '<button data-aksi="add" type="button" class="btn btn-sm btn-primary btTop">' +
                '<i class="bx bx-plus"></i> <span> Tambah Data</span>' +
                '</button>' +
                (enableExport ? exportButton : '') +
                '</div>';
            root.find('#datatable_fixed_column_filter').append(button);
            root.find('.btTop').click(function() {
                var aksi = $(this).data('aksi');
                if (aksi === 'add') {
                    MyApp.$me.aksi = 'add';
                    root.find('#myModal').modal('show');
                    idForm[0].reset();
                    idForm.find('[data-primary-key="1"]').prop('readonly', false);
                    validator.resetForm();
                } else if (aksi === 'refresh') {
                    MyApp.$me.selectorTable.ajax.reload();
                }
            });
            root.find('.btExport').click(function() {
                exportData($(this).data('export'));
            });

            var selectortable = root.find('table');
            selectortable.on('click', '.btUpdate', function() {
                idForm[0].reset();
                MyApp.$me.aksi = 'update';
                root.find('#myModal').modal('show');
                validator.resetForm();
                var dataRow = MyApp.$me.selectorTable.row($(this).closest('tr')).data();
                MyApp.setFormValues(idForm, dataRow);
                idForm.find('[data-primary-key="1"]').prop('readonly', true);
            });

            selectortable.on('click', '.btHapus', function() {
                var dataRow = MyApp.$me.selectorTable.row($(this).closest('tr')).data();
                var itemLabel = dataRow['nama_setting'] !== undefined ? dataRow['nama_setting'] : '';
                MyApp.confirm('Apakah anda yakin ingin menghapus data ' + itemLabel + '?', function () {
                    hapus(dataRow);
                }, null, 'Hapus Data', 'Ya, Hapus');
            });
        }
        });
    };

    initTable();

    idForm.submit(function(e) {
        e.preventDefault();
    });

    var print_hal = function() {
        var params = {
            option: 'admin',
            action: 'listPrint'
        };
        MyApp.ajax(params).done(function(resp) {
            if (resp.success) {
                MyApp.loadModuleFile('template/tpl_pdf.html', function(tpl) {
                    var data2 = [];
                    for (var i = 0; i < resp.result.length; i++) {
                        data2[i]={};data2[i].nama_setting = resp.result[i].nama_setting;data2[i].nilai_setting = resp.result[i].nilai_setting;data2[i].keterangan = resp.result[i].keterangan;data2[i].Tanggal_Input = resp.result[i].Tanggal_Input;data2[i].Tanggal_Updata = resp.result[i].Tanggal_Updata;
                    }
                    var dataRow = [];
                    dataRow.value = data2;
                    dataRow.judul = 'Data Print';
                    var rendered = Mustache.render(tpl, dataRow);
                    var win = window.open('', 'Title', 'toolbar=no, location=no, directories=no, status=no, menubar=no, scrollbars=yes, resizable=yes, width=1200, height=600');
                    win.document.body.innerHTML = rendered;
                    win.print();
                });
            }
        });
    };

    var simpanData = function() {
        var dataForm = MyApp.getFormValues(idForm);
        var params = {
            option: 'admin',
            action: MyApp.$me.aksi,
            data: dataForm
        };
        MyApp.ajax(params).done(function(resp) {
            if (resp.success == true) {
                root.find('#myModal').modal('hide');
                MyApp.notify(resp.msg, 'success', 'Sukses');
                MyApp.$me.selectorTable.ajax.reload();
            } else {
                MyApp.notify(resp.msg, 'danger', 'Gagal');
            }
        });
    };

    var validator = idForm.validate({
        rules: {
            nama_setting: 'required',nilai_setting: 'required',keterangan: 'required',Tanggal_Input: 'required',Tanggal_Updata: 'required',
        },
        messages: {
            nama_setting: 'Silahkan Isi Data Nama Setting',nilai_setting: 'Silahkan Isi Data Nilai Setting',keterangan: 'Silahkan Isi Data Keterangan',Tanggal_Input: 'Silahkan Isi Data Tanggal Input',Tanggal_Updata: 'Silahkan Isi Data Tanggal Updata',
        },
        submitHandler: function() {
            simpanData();
        }
    });

    var hapus = function(dataForm) {
        var params = {
            option: 'admin',
            action: 'delete',
            data: dataForm
        };
        MyApp.ajax(params).done(function(resp) {
            if (resp.success == true) {
                MyApp.notify(resp.msg, 'success', 'Sukses');
                MyApp.$me.selectorTable.ajax.reload();
            } else {
                MyApp.notify(resp.msg, 'danger', 'Gagal');
            }
        });
    };

    root.find('.modal-backdrop').addClass('hide');
    setTimeout(function() {
        MyApp.$me('.overlay').hide();
    }, 500);
}());

//# sourceURL=Setting.js
