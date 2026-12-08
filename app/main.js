/**
 * main.js
 * Script ini yang akan di load oleh ./dashboard.html
 * Selanjutnya script2 lain di folder ./app/ akan di load dibagian bawah
 * @type {Object}
 */

/**
 * Global variabel untuk aplikasi/framework
 * Induk untuk semua variabel dan Fungsi di framework
 */
window.MyApp = window.MyApp || {};

/**
 * Menampilkan notifikasi Toast modern Sneat Bootstrap 5
 * @param  {string} message Pesan yang ingin ditampilkan
 * @param  {string} type    Tipe notifikasi ('success', 'danger', 'warning', 'info', 'primary')
 * @param  {string} title   Judul notifikasi (opsional)
 */
MyApp.notify = function (message, type, title) {
    type = type || 'info';
    if (type === 'error') {
        type = 'danger';
    }

    var iconMap = {
        success: 'bx-check-circle',
        danger: 'bx-error-circle',
        warning: 'bx-alarm-exclamation',
        info: 'bx-info-circle',
        primary: 'bx-bell'
    };

    var defaultTitles = {
        success: 'Sukses',
        danger: 'Gagal',
        warning: 'Peringatan',
        info: 'Informasi',
        primary: 'Pemberitahuan'
    };

    var icon = iconMap[type] || 'bx-info-circle';
    if (!title) {
        title = defaultTitles[type] || 'Pemberitahuan';
    }

    var $container = $('#myapp-toast-container');
    if (!$container.length) {
        $container = $('<div id="myapp-toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;"></div>');
        $('body').append($container);
    }

    var safeTitle = $('<div>').text(title).html();
    var safeMessage = '';
    if (message === undefined || message === null) {
        safeMessage = '';
    } else if (typeof message === 'object') {
        try {
            safeMessage = $('<div>').text(JSON.stringify(message)).html();
        } catch (e) {
            safeMessage = $('<div>').text(String(message)).html();
        }
    } else {
        safeMessage = $('<div>').text(String(message)).html().replace(/\n/g, '<br>');
    }

    var toastHtml =
        '<div class="bs-toast toast toast-placement-ex m-2 fade bg-' + type + '" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="4000">' +
            '<div class="toast-header">' +
                '<i class="bx ' + icon + ' me-2"></i>' +
                '<div class="me-auto fw-semibold">' + safeTitle + '</div>' +
                '<button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>' +
            '</div>' +
            '<div class="toast-body">' + safeMessage + '</div>' +
        '</div>';

    var $toast = $(toastHtml);
    $container.append($toast);

    $toast.on('hidden.bs.toast', function () {
        $toast.remove();
    });

    var toastEl = $toast[0];
    if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
        var bsToast = new bootstrap.Toast(toastEl, { delay: 4000 });
        bsToast.show();
    } else if (window.bootstrap && window.bootstrap.Toast) {
        var bsToast = new window.bootstrap.Toast(toastEl, { delay: 4000 });
        bsToast.show();
    } else if ($.fn.toast) {
        $toast.toast({ delay: 4000 }).toast('show');
    } else {
        $toast.addClass('show');
        setTimeout(function () {
            $toast.remove();
        }, 4000);
    }
};

/**
 * Helper konfirmasi modal Bootstrap 5 modern pengganti confirm(...) native browser
 * @param  {string}   message   Pesan konfirmasi
 * @param  {Function} onConfirm Callback ketika pengguna menekan tombol konfirmasi
 * @param  {Function} onCancel  Callback ketika pengguna membatalkan / menutup modal (opsional)
 * @param  {string}   title     Judul modal konfirmasi (default: 'Konfirmasi')
 * @param  {string}   btnText   Teks tombol aksi (default: 'Ya, Lanjutkan')
 */
MyApp.confirm = function (message, onConfirm, onCancel, title, btnText) {
    title = title || 'Konfirmasi';
    btnText = btnText || 'Ya, Lanjutkan';

    var $modal = $('#myapp-confirm-modal');
    if (!$modal.length) {
        var modalHtml =
            '<div class="modal fade" id="myapp-confirm-modal" tabindex="-1" aria-hidden="true" style="z-index: 1095;">' +
                '<div class="modal-dialog modal-dialog-centered modal-sm">' +
                    '<div class="modal-content border-0 shadow">' +
                        '<div class="modal-header border-0 pb-0">' +
                            '<h5 class="modal-title fs-6 fw-bold text-primary d-flex align-items-center">' +
                                '<i class="bx bx-help-circle me-2 fs-5"></i><span class="myapp-confirm-title">Konfirmasi</span>' +
                            '</h5>' +
                            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' +
                        '</div>' +
                        '<div class="modal-body py-3">' +
                            '<p class="myapp-confirm-message mb-0 text-secondary"></p>' +
                        '</div>' +
                        '<div class="modal-footer border-0 pt-0">' +
                            '<button type="button" class="btn btn-outline-secondary btn-cancel" data-bs-dismiss="modal">Batal</button>' +
                            '<button type="button" class="btn btn-primary btn-confirm">Ya, Lanjutkan</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
        $modal = $(modalHtml);
        $('body').append($modal);
    }

    $modal.find('.myapp-confirm-title').text(title);
    var safeMessage = (message === undefined || message === null) ? '' : String(message);
    $modal.find('.myapp-confirm-message').html($('<div>').text(safeMessage).html().replace(/\n/g, '<br>'));
    $modal.find('.btn-confirm').text(btnText);

    var isConfirmed = false;
    var modalEl = $modal[0];
    var bsModal = null;
    if (window.bootstrap && window.bootstrap.Modal) {
        bsModal = window.bootstrap.Modal.getOrCreateInstance ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : new window.bootstrap.Modal(modalEl);
    }

    $modal.off('show.bs.modal.myappConfirm').on('show.bs.modal.myappConfirm', function () {
        setTimeout(function () {
            $('.modal-backdrop').not('.myapp-confirm-backdrop').last().css('z-index', 1090).addClass('myapp-confirm-backdrop');
        }, 0);
    });

    $modal.find('.btn-confirm').off('click.myappConfirm').on('click.myappConfirm', function () {
        isConfirmed = true;
        if (bsModal) {
            bsModal.hide();
        } else if ($.fn.modal) {
            $modal.modal('hide');
        } else {
            $modal.removeClass('show').hide();
        }
        if (typeof onConfirm === 'function') {
            onConfirm();
        }
    });

    $modal.off('hidden.bs.modal.myappConfirm').one('hidden.bs.modal.myappConfirm', function () {
        if (!isConfirmed && typeof onCancel === 'function') {
            onCancel();
        }
    });

    if (bsModal) {
        bsModal.show();
    } else if ($.fn.modal) {
        $modal.modal('show');
    } else {
        $modal.addClass('show').show();
    }
};

/**
 * Interceptor global window.alert agar tidak memunculkan popup native "localhost says..."
 */
window.alert = function (message) {
    if (window.MyApp && typeof window.MyApp.notify === 'function') {
        var msgStr = String(message || '');
        var isSuccess = /berhasil|sukses|success/i.test(msgStr);
        var isError = /gagal|error|failed|salah/i.test(msgStr);
        var type = isSuccess ? 'success' : (isError ? 'danger' : 'info');
        var title = isSuccess ? 'Sukses' : (isError ? 'Gagal' : 'Pemberitahuan');
        window.MyApp.notify(msgStr, type, title);
    } else {
        console.warn('[Alert]', message);
    }
};

/**
 * Konfigurasi Default & Event Handler Global DataTables Sneat
 */
if (window.$ && $.fn && $.fn.dataTable) {
    $.extend(true, $.fn.dataTable.defaults, {
        autoWidth: false,
        pageLength: 10,
        language: {
            search: "",
            searchPlaceholder: "Cari data...",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
            infoEmpty: "Menampilkan 0 sampai 0 dari 0 data",
            infoFiltered: "(disaring dari _MAX_ total data)",
            zeroRecords: "Tidak ada data yang cocok",
            emptyTable: "Belum ada data tersedia",
            paginate: {
                first: '<i class="bx bx-chevrons-left"></i>',
                previous: '<i class="bx bx-chevron-left"></i>',
                next: '<i class="bx bx-chevron-right"></i>',
                last: '<i class="bx bx-chevrons-right"></i>'
            }
        }
    });

    $(document).on('init.dt', function (e, settings) {
        var $table = $(e.target);
        var $wrapper = $(settings && settings.nTableWrapper ? settings.nTableWrapper : $table.closest('.dataTables_wrapper'));

        // Styling select length
        $wrapper.find('.dataTables_length select').addClass('form-select form-select-sm w-auto d-inline-block');
        $wrapper.find('.dataTables_length label').addClass('d-inline-flex align-items-center gap-2 mb-0');

        // Styling input search filter
        var $filterInput = $wrapper.find('.dataTables_filter input');
        $filterInput.addClass('form-control form-control-sm d-inline-block');
        if (!$filterInput.attr('placeholder')) {
            $filterInput.attr('placeholder', 'Cari data...');
        }
        $wrapper.find('.dataTables_filter label').addClass('d-inline-flex align-items-center gap-2 mb-0');

        // Sembunyikan default search jika card/header sudah memiliki custom search box
        var $scope = $table.closest('.card, .app-panel');
        if (!$scope.length) {
            $scope = $table.closest('#content-id');
        }
        if ($scope.length) {
            var hasCustomSearch = $scope.find('.search-user, .search-lock, .search-module, .search-action, .search-log, .search-registry, .search-group').length > 0 ||
                $scope.find('.card-header input[class*="search-"], .box-header input[class*="search-"]').length > 0;
            if (hasCustomSearch) {
                $wrapper.find('.dataTables_filter').hide();
            }
        }
    });

    $(document).on('draw.dt', function (e, settings) {
        var $table = $(e.target);
        var $wrapper = $(settings && settings.nTableWrapper ? settings.nTableWrapper : $table.closest('.dataTables_wrapper'));
        var $paginate = $wrapper.find('.dataTables_paginate');

        $paginate.find('ul').addClass('pagination mb-0');
        $paginate.find('li').addClass('page-item');
        $paginate.find('a').addClass('page-link d-inline-flex align-items-center justify-content-center');
    });
}

$(document).ready(function () {
    // Guard against enumerable properties on String.prototype (e.g. bootstrap-fileinput setTokens)
    // which breaks DataTables 1.10.0 empty search filtering in jQuery 3.x ($.map object branch)
    (function () {
        var d = Object.getOwnPropertyDescriptor(String.prototype, 'setTokens');
        if (d && d.enumerable) {
            Object.defineProperty(String.prototype, 'setTokens', {
                value: d.value,
                writable: true,
                configurable: true,
                enumerable: false
            });
        }
    })();

    MyApp.csrfToken = $('meta[name="csrf-token"]').attr('content') || '';
    $.ajaxSetup({
        beforeSend: function(xhr, settings) {
            var url = settings.url || '';
            var isExternal = /^https?:\/\//i.test(url) && url.indexOf(window.location.origin) !== 0;
            if (!isExternal && MyApp.csrfToken) {
                xhr.setRequestHeader('X-CSRF-Token', MyApp.csrfToken);
            }
        }
    });
    // Untuk menyimpan master data Global aplikasi (dataStore)
    MyApp.ds = {};

    /**
     * Render main template ke content area aplikasi
     * @param  {array} data data yang akan di render ke template dengan Mustache
     * @return content yang akan tampil
     */
    MyApp.renderMainTpl = function (data, callback) {
        var html;
        // Jika yg diload buka tipe 'window', misal tipe: panel
        if (!MyApp.curWindow) {
            html = Mustache.render(MyApp[MyApp.curMod].tpl, data || {});
            $('#content-id').html(html);
        } else {
            // Jika tipe 'window' modal
            var cw = MyApp.curWindow;
            html = Mustache.render(cw[cw.curMod].tpl, data || {});
            $('#myAppModal').addClass(cw.curModClass);
            $('#myAppModal .modal-content').html(html);
            if ($.isFunction(callback)) {
                MyApp.modal.on('shown.bs.modal.myapp', function (e) {
                    callback(e);
                    MyApp.modal.off('shown.bs.modal.myapp');
                });
            }
            MyApp.modal.modal('show');
        }
    };

    /**
     * Mengambil main template dari current module
     * @return {string} html template (NamaModule.html)
     */
    MyApp.getMainTpl = function () {
        var cur = MyApp.curWindow ? MyApp.curWindow : MyApp;
        return cur[cur.curMod].tpl;
    };

    /**
     * Mengambil bagian template dari main template
     * template diletakkan diantara <script id="tpl-xyz" type="x-tmpl-mustache"></script>
     * @param  {string} selector jQuery : id, class, dll
     * @return {string}          string template
     */
    MyApp.getTemplate = function (selector) {
        var tpl = $(MyApp.getMainTpl()).find(selector);
        return tpl ? tpl.html() : '';
    };

    // Jika param adalah array string, maka itu adalah [option, action]
    // jika object maka akan di merge dengan defParam
    MyApp.ajax = function (param, callback) {
        var cur = MyApp.curWindow ? MyApp.curWindow : MyApp;
        var defParam = {
            Module: cur.curMod
        };

        // Jika parameter adalah array, jadikan object
        // result = {
        //    option : param[0],
        //    action = param[1],
        //    par1 = param[2],
        //    par2 = param[3],
        //    ...}
        if ($.isArray(param)) {
            var tmp = {};
            for (var i = 0; i < param.length; i++) {
                if (i === 0) {
                    tmp.option = param[i];
                } else if (i === 1) {
                    tmp.action = param[i];
                } else {
                    tmp['par' + (i - 1)] = param[i];
                }
            }
            param = tmp;
        }

        return $.ajax({
            url: 'service.php',
            type: 'GET',
            cache: false,
            dataType: 'json',
            data: $.extend(defParam, param)
        })
            .done(callback)
            .fail(function (jqxhr, status, error) {
                console.log('error' + status);
            })
            .always(function (data, status, obj) {
                // status : "success", "notmodified", "nocontent", "error", "timeout", "abort", or "parsererror"
                if (status === 'success') {
                    //  x == null artinya -> (variable === undefined || variable === null)
                    if (data.success != null && (data.success === false)) {
                        MyApp.notify(data.msg, 'danger', 'Gagal');
                    }
                } else if (status === 'parsererror') {
                    console.log(data.responseText);
                    var errMsg = (obj && obj.message) ? obj.message : '';
                    MyApp.notify('Parse Error: ' + errMsg, 'danger', 'Error');
                } else {
                    MyApp.notify('Error status: ' + status, 'danger', 'Error');
                }
            });
    };

    $.getScript('app/util.js');
    $.getScript('app/module.js').done(function () {
        $.getScript('app/dashboard.js')
    });
});
