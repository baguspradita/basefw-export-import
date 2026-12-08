// Script ini dijalankan setelah template utama *.html selesai diload.
(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');
    MyApp.$me('.overlay').hide();

    var userTable = null;
    var selectedGroup = { group_id: 'all', description: 'Semua User' };
    var maxH = MyApp.getContentHeight() - 88;
    var unitEnabled = false;
    var unitOptions = [];
    var groupRows = [];
    var groupFormMode = 'add';
    var passwordCheckTimer = null;
    var passwordCheckRequest = 0;

    function getPasswordMessage(input) {
        return input.closest('.form-group').find('.password-check-message');
    }

    function setPasswordMessage(input, state, message) {
        var el = getPasswordMessage(input);
        el.removeClass('text-muted text-danger text-success').addClass(state);
        el.text(message || '');
    }

    function checkPasswordOnServer(input, immediate) {
        var value = input.val();
        var requestId = ++passwordCheckRequest;

        window.clearTimeout(passwordCheckTimer);
        if (!value) {
            setPasswordMessage(input, 'text-muted', '');
            return;
        }

        setPasswordMessage(input, 'text-muted', 'Memeriksa password...');
        passwordCheckTimer = window.setTimeout(function() {
            MyApp.ajax({
                option: 'user',
                action: 'checkPassword',
                data: {
                    password: value
                }
            }).done(function(resp) {
                if (requestId !== passwordCheckRequest) {
                    return;
                }
                setPasswordMessage(input, resp.valid ? 'text-success' : 'text-danger', resp.msg);
            });
        }, immediate ? 0 : 350);
    }

    function setSelectedGroup(group) {
        selectedGroup = group || { group_id: 'all', description: 'Semua User' };
        MyApp.$me('.current-scope').text(selectedGroup.description || 'Semua User');
        MyApp.$me('.scope-users').text(selectedGroup.group_id === 'all' ? 'Semua' : selectedGroup.group_id);
        MyApp.$me('.add-user').toggleClass('disabled', selectedGroup.group_id === 'all');
        MyApp.$me('.edit-group, .delete-group').toggleClass('disabled', selectedGroup.group_id === 'all');
        MyApp.$me('.group-list-item').removeClass('active');
        MyApp.$me('.group-list-item').filter(function() {
            return $(this).attr('data-group-id') === selectedGroup.group_id;
        }).addClass('active');
        reloadUsers();
    }

    function loadUnits() {
        MyApp.ajax({ option: 'user', action: 'unitList' }).done(function(resp) {
            unitEnabled = !!resp.enabled;
            unitOptions = resp.result || [];
            $('.user-unit-row').toggle(unitEnabled);
            renderUnitOptions();
            if (userTable) {
                userTable.column(6).visible(unitEnabled);
            }
        });
    }

    function renderUnitOptions(selectedValue) {
        var select = $('.id-unit-kerja');
        select.html('<option value="">-- pilih unit --</option>');
        $.each(unitOptions, function(index, unit) {
            var label = (unit.kode_unit_kerja ? unit.kode_unit_kerja + ' - ' : '') + unit.unit_kerja;
            select.append('<option value="' + unit.id_unit_kerja + '">' + label + '</option>');
        });
        if (selectedValue != null && selectedValue !== '') {
            select.val(String(selectedValue));
        }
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

    function loadAvailableUsers(groupId) {
        var cbUser = $('.user_terdaftar');
        cbUser.html('<option value="">-- pilih user terdaftar --</option>');

        if (!groupId || groupId === 'all') {
            return;
        }

        MyApp.ajax({
            option: 'user',
            action: 'available',
            group_id: groupId
        }).done(function(resp) {
            $.each(resp.result || [], function(index, val) {
                cbUser.append('<option value="' + val.user_id + '">' + val.nama + '</option>');
            });
        });
    }

    function reloadUsers() {
        var groupId = selectedGroup && selectedGroup.group_id ? selectedGroup.group_id : 'all';
        MyApp.$me('.overlay').show();
        MyApp.ajax({ option: 'user', action: 'list', par1: groupId }).done(function(resp) {
            var rows = resp.result || [];
            var activeRows = 0;
            $.each(rows, function(index, row) {
                if (parseInt(row.active, 10) === 1) {
                    activeRows++;
                }
            });
            MyApp.$me('.total-users').text(rows.length);
            MyApp.$me('.active-users').text(activeRows);
            if (userTable) {
                userTable.clear().rows.add(rows).draw();
            }
        }).always(function() {
            MyApp.$me('.overlay').hide();
        });
    }

    function reloadGroups() {
        MyApp.ajax({ option: 'group', action: 'list' }).done(function(resp) {
            groupRows = resp.result || [];
            MyApp.$me('.group-total').text(groupRows.length);
            renderGroups(groupRows);
        });
    }

    function renderGroups(rows) {
        var wrap = MyApp.$me('.group-list');
        wrap.empty();
        if (!rows.length) {
            wrap.html('<div class="group-empty">Belum ada group</div>');
            return;
        }
        $.each(rows, function(index, group) {
            var item = $('<button type="button" class="group-list-item">')
                .attr('data-group-id', group.group_id)
                .data('item', group)
                .append('<span class="group-name">' + group.description + '</span>')
                .append('<span class="group-meta">' + group.group_id + '</span>')
                .append('<span class="group-count">' + (group.user || 0) + '</span>');
            if (selectedGroup && selectedGroup.group_id === group.group_id) {
                item.addClass('active');
            }
            wrap.append(item);
        });
    }

    function findSelectedGroupRow() {
        if (!selectedGroup || selectedGroup.group_id === 'all') {
            return null;
        }
        for (var i = 0; i < groupRows.length; i++) {
            if (groupRows[i].group_id === selectedGroup.group_id) {
                return groupRows[i];
            }
        }
        return null;
    }

    function openGroupModal(mode, data) {
        groupFormMode = mode;
        data = data || {};
        $('#form-group').trigger('reset');
        $('#group-row-id').val(data.id || '');
        $('#group-id-input').val(data.group_id || '').prop('readonly', mode === 'edit');
        $('#group-description-input').val(data.description || '');
        $('#group-footer-input').val(data.isi_footer || '');
        $('#group-active-input').prop('checked', mode === 'add' || data.active == 1);
        $('.group-modal-title').text(mode === 'add' ? 'Tambah Group' : 'Edit Group');
        showModal('#groupModal');
    }

    function groupBadges(groupsText) {
        if (!groupsText) {
            return '<span class="badge bg-label-secondary">-</span>';
        }
        return $.map(groupsText.split(','), function(group) {
            var trimmed = $.trim(group);
            return '<span class="badge rounded-pill bg-label-primary me-1 mb-1">' + trimmed + '</span>';
        }).join(' ');
    }

    function renderActionButtons(item) {
        var isAll = !selectedGroup || selectedGroup.group_id === 'all';
        var removeDisabled = isAll ? ' disabled' : '';
        var removeTitle = isAll ? 'Pilih group untuk mengeluarkan user' : 'Keluarkan dari group';
        return '<div class="d-flex gap-1 justify-content-center">' +
            '<button type="button" class="btn btn-xs btn-primary btEditUser" title="Edit user"><i class="bx bx-edit"></i></button>' +
            '<button type="button" class="btn btn-xs btn-warning btPasswordUser" title="Ganti Password"><i class="bx bx-key"></i></button>' +
            '<button type="button" class="btn btn-xs btn-danger btRemoveUser' + removeDisabled + '" title="' + removeTitle + '"' + (isAll ? ' disabled' : '') + '><i class="bx bx-user-minus"></i></button>' +
            '</div>';
    }

    MyApp.module.openModal = function(flag, data) {
        if (flag === 'add' && (!selectedGroup || selectedGroup.group_id === 'all')) {
            MyApp.notify('Pilih group terlebih dahulu dari panel kanan', 'warning', 'Peringatan');
            return;
        }

        $('.submit').attr({ type: 'submit', form: 'form-user', value: 'new' });
        $('#form-user').trigger('reset');
        $('#flag').val(flag);
        $('#group-id').val(selectedGroup.group_id || data.group_id || '');
        $('#isadmin').prop('checked', false);
        renderUnitOptions('');
        $('.username').attr('readonly', false);
        $('.password').prop('required', flag === 'add');
        $('.password-row').toggle(flag === 'add');
        $('.existing-user-row').toggle(flag === 'add');
        $('.user-unit-row').toggle(unitEnabled);

        if (flag === 'add') {
            $('.modal-title').text('Tambah User Baru di ' + selectedGroup.description);
        } else {
            MyApp.setFormValues('#form-user', data);
            $('#group-id').val(data.group_id || selectedGroup.group_id || '');
            renderUnitOptions(data.id_unit_kerja);
            $('#flag').val('edit');
            $('#isadmin').prop('checked', data.isadmin == 1);
            $('.modal-title').text('Edit ' + data.nama);
            $('.password').prop('required', false).val('');
            $('.username').attr('readonly', true);
        }

        $('#myModal')
            .off('shown.bs.modal.usermgmt')
            .on('shown.bs.modal.usermgmt', function() {
                loadAvailableUsers($('#group-id').val());
            })
            .off('hide.bs.modal.usermgmt')
            .on('hide.bs.modal.usermgmt', function() {
                reloadGroups();
                reloadUsers();
            });
        showModal('#myModal');
    };

    function openPasswordModal(data) {
        $('#form-password').trigger('reset');
        $('#password-user-id').val(data.user_id);
        $('.password-user-name').text(data.nama + ' (' + data.username + ')');
        showModal('#passwordModal');
    }

    $('#btAddUser').off('click.usermgmt').on('click.usermgmt', function() {
        var userId = $('.user_terdaftar').val();
        var groupId = $('.group-id').val();

        if (!userId || !groupId) {
            MyApp.notify('Pilih user terdaftar terlebih dahulu', 'warning', 'Peringatan');
            return;
        }

        MyApp.ajax({
            option: 'user',
            action: 'addExisting',
            userid: userId,
            group_id: groupId
        }).done(function(resp) {
            if (resp.success) {
                $('.user_terdaftar').val('');
                MyApp.notify(resp.msg || 'Berhasil menyimpan data', 'success', 'Sukses');
                hideModal('#myModal');
            }
        });
    });

    $('#form-user').off('submit.usermgmt').on('submit.usermgmt', function(e) {
        if (e.isDefaultPrevented()) {
            return;
        }

        e.preventDefault();
        var datastring = $('#form-user').serializeArray();
        var flag = $('#flag').val();
        var password = $('#password').val();
        var passwordConfirm = $('#inputPasswordConfirm').val();

        if ((flag === 'add' || password !== '') && password !== passwordConfirm) {
            MyApp.notify('Konfirmasi password tidak cocok', 'warning', 'Peringatan');
            $('#inputPasswordConfirm').focus();
            return;
        }

        MyApp.ajax({
            option: 'user',
            action: flag === 'add' ? 'add' : 'edit',
            data: datastring
        }).done(function(resp) {
            if (resp.success) {
                MyApp.notify(resp.msg || 'Berhasil menyimpan data', 'success', 'Sukses');
                hideModal('#myModal');
            }
        });
    });

    $('#form-password').off('submit.usermgmt').on('submit.usermgmt', function(e) {
        e.preventDefault();
        var pwd = $('#password-new').val();
        var pwd2 = $('#password-confirm').val();

        if (pwd !== pwd2) {
            MyApp.notify('Konfirmasi password tidak cocok', 'warning', 'Peringatan');
            return;
        }

        MyApp.ajax({
            option: 'user',
            action: 'password',
            data: $('#form-password').serializeArray()
        }).done(function(resp) {
            if (resp.success) {
                MyApp.notify(resp.msg || 'Password berhasil diperbarui', 'success', 'Sukses');
                hideModal('#passwordModal');
            }
        });
    });

    $(document)
        .off('keyup.usermgmt-check-password change.usermgmt-check-password', '#password, #password-new')
        .on('keyup.usermgmt-check-password change.usermgmt-check-password', '#password, #password-new', function(e) {
            checkPasswordOnServer($(this), e.type === 'change');
        });

    $(document)
        .off('mousedown.usermgmt-password touchstart.usermgmt-password keydown.usermgmt-password', '.toggle-password')
        .on('mousedown.usermgmt-password touchstart.usermgmt-password keydown.usermgmt-password', '.toggle-password', function(e) {
            if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) {
                return;
            }
            $($(this).attr('data-password-target')).attr('type', 'text');
        })
        .off('mouseup.usermgmt-password mouseleave.usermgmt-password touchend.usermgmt-password touchcancel.usermgmt-password keyup.usermgmt-password blur.usermgmt-password', '.toggle-password')
        .on('mouseup.usermgmt-password mouseleave.usermgmt-password touchend.usermgmt-password touchcancel.usermgmt-password keyup.usermgmt-password blur.usermgmt-password', '.toggle-password', function() {
            $($(this).attr('data-password-target')).attr('type', 'password');
        });

    function initUserTable() {
        var dt = MyApp.$me('#table_users');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        userTable = dt.DataTable({
            destroy: true,
            responsive: false,
            scrollX: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[2, 'asc']],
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
                    width: '120px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        return renderActionButtons(row);
                    }
                },
                {
                    data: 'username',
                    render: function(data) {
                        return '<span class="fw-semibold">' + (data || '-') + '</span>';
                    }
                },
                {
                    data: 'nama',
                    defaultContent: '-'
                },
                {
                    data: 'email',
                    defaultContent: '-'
                },
                {
                    data: 'nohp',
                    defaultContent: '-'
                },
                {
                    data: 'unit_kerja',
                    defaultContent: '-',
                    visible: unitEnabled
                },
                {
                    data: 'active',
                    width: '70px',
                    className: 'text-center',
                    render: function(data) {
                        if (parseInt(data, 10) === 1) {
                            return '<span class="badge bg-label-success">Aktif</span>';
                        }
                        return '<span class="badge bg-label-secondary">Nonaktif</span>';
                    }
                },
                {
                    data: 'user_groups',
                    orderable: false,
                    searchable: false,
                    render: function(data) {
                        return groupBadges(data);
                    }
                }
            ],
            language: {
                emptyTable: 'Tidak ada user',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ user',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 user',
                infoFiltered: '(disaring dari _MAX_ total user)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            }
        });
    }

    MyApp.$me('#table_users')
        .off('click.usermgmt')
        .on('click.usermgmt', '.btEditUser', function(e) {
            e.stopPropagation();
            if (!userTable) return;
            var item = userTable.row($(this).closest('tr')).data();
            if (item) {
                MyApp.module.openModal('edit', item);
            }
        })
        .on('click.usermgmt', '.btPasswordUser', function(e) {
            e.stopPropagation();
            if (!userTable) return;
            var item = userTable.row($(this).closest('tr')).data();
            if (item) {
                openPasswordModal(item);
            }
        })
        .on('click.usermgmt', '.btRemoveUser', function(e) {
            e.stopPropagation();
            if ($(this).hasClass('disabled') || $(this).prop('disabled')) {
                MyApp.notify('Pilih group terlebih dahulu dari panel kanan', 'warning', 'Peringatan');
                return;
            }
            if (!userTable) return;
            var item = userTable.row($(this).closest('tr')).data();
            if (!item) return;
            MyApp.confirm('Keluarkan user ' + item.username + ' dari group ' + selectedGroup.group_id + '?', function () {
                var payload = $.extend({}, item, { group_id: selectedGroup.group_id });
                MyApp.ajax({ option: 'user', action: 'delete', data: payload }).done(function(resp) {
                    if (resp.success) {
                        MyApp.notify(resp.msg || 'User berhasil dikeluarkan dari group', 'success', 'Sukses');
                        reloadUsers();
                        reloadGroups();
                    } else {
                        MyApp.notify(resp.msg || 'Gagal mengeluarkan user', 'danger', 'Gagal');
                    }
                });
            }, null, 'Keluarkan User', 'Ya, Keluarkan');
        });

    MyApp.$me('#table_users tbody').off('click.usermgmt-row').on('click.usermgmt-row', 'tr', function() {
        MyApp.$me('#table_users tbody tr').removeClass('selected');
        $(this).addClass('selected');
    });

    MyApp.$me('.add-user').off('click.usermgmt').on('click.usermgmt', function() {
        MyApp.module.openModal('add', selectedGroup || {});
    });

    MyApp.$me('.refresh-user').off('click.usermgmt').on('click.usermgmt', function() {
        reloadUsers();
        reloadGroups();
    });

    MyApp.$me()
        .off('click.usermgmt-group')
        .on('click.usermgmt-group', '.all-users-filter', function(e) {
            e.preventDefault();
            setSelectedGroup({ group_id: 'all', description: 'Semua User' });
        })
        .on('click.usermgmt-group', '.group-list-item', function(e) {
            e.preventDefault();
            setSelectedGroup($(this).data('item'));
        })
        .on('click.usermgmt-group', '.add-group', function(e) {
            e.preventDefault();
            openGroupModal('add', {});
        })
        .on('click.usermgmt-group', '.edit-group', function(e) {
            e.preventDefault();
            if ($(this).hasClass('disabled')) {
                MyApp.notify('Pilih group terlebih dahulu', 'warning', 'Peringatan');
                return;
            }
            openGroupModal('edit', findSelectedGroupRow());
        })
        .on('click.usermgmt-group', '.delete-group', function(e) {
            e.preventDefault();
            var group = findSelectedGroupRow();
            if (!group) {
                MyApp.notify('Pilih group terlebih dahulu', 'warning', 'Peringatan');
                return;
            }
            MyApp.confirm('Hapus group ' + group.group_id + '?', function () {
                MyApp.ajax({ option: 'group', action: 'delete', data: group }).done(function(resp) {
                    if (resp.success) {
                        MyApp.notify(resp.msg || 'Group berhasil dihapus', 'success', 'Sukses');
                        setSelectedGroup({ group_id: 'all', description: 'Semua User' });
                        reloadGroups();
                    } else {
                        MyApp.notify(resp.msg || 'Gagal menghapus group', 'danger', 'Gagal');
                    }
                });
            }, null, 'Hapus Group', 'Ya, Hapus');
        });

    $('#form-group').off('submit.usermgmt').on('submit.usermgmt', function(e) {
        e.preventDefault();
        var data = {};
        $.each($('#form-group').serializeArray(), function(_, row) {
            data[row.name] = row.value;
        });
        data.active = $('#group-active-input').is(':checked') ? 1 : 0;

        MyApp.ajax({
            option: 'group',
            action: groupFormMode === 'add' ? 'add' : 'edit',
            data: data
        }).done(function(resp) {
            if (resp.success) {
                hideModal('#groupModal');
                reloadGroups();
                if (groupFormMode === 'edit') {
                    setSelectedGroup({ group_id: data.group_id, description: data.description });
                }
            }
        });
    });

    MyApp.$me('.search-user').off('input.usermgmt').on('input.usermgmt', function() {
        if (userTable) {
            userTable.search(this.value).draw();
        }
    });

    MyApp.$me('.search-group').on('input', function() {
        var key = this.value.toLowerCase();
        var rows = key.length < 3 ? groupRows : $.grep(groupRows, function(group) {
            return ((group.group_id || '') + ' ' + (group.description || '')).toLowerCase().indexOf(key) !== -1;
        });
        renderGroups(rows);
    });

    initUserTable();
    loadUnits();
    reloadGroups();
    setSelectedGroup(selectedGroup);
})();
//# sourceURL=UserManagement.js
