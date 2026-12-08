(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss();

    var root = MyApp.$me();

    function request(action, data) {
        data = data || {};
        data.Module = 'Post';
        data.option = 'post';
        data.action = action;
        return $.ajax({
            url: 'service.php',
            type: 'POST',
            dataType: 'json',
            data: data
        });
    }

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function showMessage(selector, ok, msg) {
        var el = root.find(selector);
        el.removeClass('alert-success alert-danger').addClass(ok ? 'alert-success' : 'alert-danger');
        el.html(msg || '').show();
    }

    function activateTab(selector) {
        var trigger = root.find('.post-tabs [data-bs-target="' + selector + '"]')[0];
        if (trigger && window.bootstrap && window.bootstrap.Tab) {
            window.bootstrap.Tab.getOrCreateInstance(trigger).show();
            return;
        }
        root.find('.post-tabs a[href="' + selector + '"]').tab('show');
    }

    function clearForm() {
        root.find('.form-post')[0].reset();
        root.find('.post-id').val('');
        root.find('.post-allow-comments').prop('checked', true);
        root.find('.post-editor-msg').hide();
    }

    function loadPosts() {
        request('list', { keyword: root.find('.post-search').val() }).done(function(resp) {
            var rows = '';
            $.each(resp.result || [], function(_, item) {
                var commentText = parseInt(item.allow_comments, 10) === 1 ? 'Aktif' : 'Nonaktif';
                rows += '<tr>' +
                    '<td>' + esc(item.title) + '</td>' +
                    '<td><code>' + esc(item.slug) + '</code></td>' +
                    '<td>' + esc(item.status) + '</td>' +
                    '<td>' + commentText + '</td>' +
                    '<td>' + esc(item.published_at || '-') + '</td>' +
                    '<td>' +
                        '<button class="btn btn-xs btn-primary btn-edit-post" title="Edit post" data-bs-toggle="tooltip" data-id="' + item.id + '"><i class="bx bx-edit"></i></button> ' +
                        '<a class="btn btn-xs btn-label-secondary" title="Lihat di halaman publik" data-bs-toggle="tooltip" href="berita/' + esc(item.slug) + '" target="_blank"><i class="bx bx-link-external"></i></a> ' +
                        '<button class="btn btn-xs btn-danger btn-delete-post" title="Hapus post" data-bs-toggle="tooltip" data-id="' + item.id + '"><i class="bx bx-trash"></i></button>' +
                    '</td>' +
                '</tr>';
            });
            root.find('.table-posts tbody').html(rows || '<tr><td colspan="6" class="text-center">Belum ada post</td></tr>');
            root.find('[data-bs-toggle="tooltip"]').each(function() {
                if (window.bootstrap && window.bootstrap.Tooltip) {
                    window.bootstrap.Tooltip.getOrCreateInstance(this);
                } else if ($.fn.tooltip) {
                    $(this).tooltip();
                }
            });
        });
    }

    function loadComments() {
        request('comments').done(function(resp) {
            var rows = '';
            $.each(resp.result || [], function(_, item) {
                rows += '<tr>' +
                    '<td>' + esc(item.post_title || '-') + '</td>' +
                    '<td>' + esc(item.author_name) + '<br><small>' + esc(item.author_email) + '</small></td>' +
                    '<td class="comment-body">' + esc(item.body) + '</td>' +
                    '<td><select class="form-control input-sm comment-status" data-id="' + item.id + '">' +
                        '<option value="pending"' + (item.status === 'pending' ? ' selected' : '') + '>pending</option>' +
                        '<option value="approved"' + (item.status === 'approved' ? ' selected' : '') + '>approved</option>' +
                        '<option value="spam"' + (item.status === 'spam' ? ' selected' : '') + '>spam</option>' +
                    '</select></td>' +
                    '<td>' + esc(item.created_at) + '</td>' +
                    '<td><button class="btn btn-xs btn-danger btn-delete-comment" data-id="' + item.id + '"><i class="bx bx-trash"></i></button></td>' +
                '</tr>';
            });
            root.find('.table-comments tbody').html(rows || '<tr><td colspan="6" class="text-center">Belum ada komentar</td></tr>');
        });
    }

    function loadSettings() {
        request('settings').done(function(resp) {
            root.find('.setting-comments-enabled').prop('checked', resp.result && resp.result.comments_enabled === '1');
        });
    }

    root.on('click', '.btn-new-post', function() {
        clearForm();
        activateTab('#post-form-panel');
    });

    root.on('click', '.btn-refresh-post', loadPosts);
    root.on('keyup', '.post-search', function(e) {
        if (e.keyCode === 13 || root.find('.post-search').val().length === 0) {
            loadPosts();
        }
    });

    root.on('click', '.btn-cancel-post', function() {
        clearForm();
        activateTab('#post-list-panel');
    });

    root.on('click', '.btn-edit-post', function() {
        request('get', { id: $(this).data('id') }).done(function(resp) {
            if (!resp.success) {
                MyApp.notify(resp.msg || 'Post tidak ditemukan', 'danger', 'Gagal');
                return;
            }
            var item = resp.result;
            root.find('.post-id').val(item.id);
            root.find('.post-title').val(item.title);
            root.find('.post-slug').val(item.slug);
            root.find('.post-content').val(item.content);
            root.find('.post-status').val(item.status);
            root.find('.post-allow-comments').prop('checked', parseInt(item.allow_comments, 10) === 1);
            root.find('.post-editor-msg').hide();
            activateTab('#post-form-panel');
        });
    });

    root.on('click', '.btn-delete-post', function() {
        var id = $(this).data('id');
        MyApp.confirm('Hapus post ini beserta komentarnya?', function () {
            request('delete', { id: id }).done(function(resp) {
                if (!resp.success) {
                    MyApp.notify(resp.msg || 'Gagal menghapus post', 'danger', 'Gagal');
                    return;
                }
                MyApp.notify(resp.msg || 'Post berhasil dihapus', 'success', 'Sukses');
                loadPosts();
                loadComments();
            });
        }, null, 'Hapus Post', 'Ya, Hapus');
    });

    root.on('submit', '.form-post', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        var payload = {};
        $.each(data, function(_, item) { payload[item.name] = item.value; });
        payload.allow_comments = root.find('.post-allow-comments').is(':checked') ? '1' : '0';
        request('save', payload).done(function(resp) {
            showMessage('.post-editor-msg', resp.success, resp.msg);
            if (resp.success) {
                if (resp.result && resp.result.id) {
                    root.find('.post-id').val(resp.result.id);
                    root.find('.post-slug').val(resp.result.slug);
                }
                loadPosts();
            }
        });
    });

    root.on('change', '.comment-status', function() {
        request('comment_update', { id: $(this).data('id'), status: $(this).val() }).done(function(resp) {
            if (!resp.success) {
                MyApp.notify(resp.msg || 'Gagal update komentar', 'danger', 'Gagal');
            }
        });
    });

    root.on('click', '.btn-delete-comment', function() {
        var id = $(this).data('id');
        MyApp.confirm('Hapus komentar ini?', function () {
            request('comment_delete', { id: id }).done(function(resp) {
                if (resp.success) {
                    MyApp.notify(resp.msg || 'Komentar berhasil dihapus', 'success', 'Sukses');
                    loadComments();
                } else {
                    MyApp.notify(resp.msg || 'Gagal menghapus komentar', 'danger', 'Gagal');
                }
            });
        }, null, 'Hapus Komentar', 'Ya, Hapus');
    });

    root.on('submit', '.form-post-setting', function(e) {
        e.preventDefault();
        request('settings_save', {
            comments_enabled: root.find('.setting-comments-enabled').is(':checked') ? '1' : '0'
        }).done(function(resp) {
            showMessage('.setting-msg', resp.success, resp.msg);
        });
    });

    loadPosts();
    loadComments();
    loadSettings();
}());

//# sourceURL=Post.js
