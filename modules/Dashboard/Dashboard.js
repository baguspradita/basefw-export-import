(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css?v=20260518-dashboard');

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function renderDashboard(data) {
        var root = MyApp.$me();
        root.find('.stat-modules').text(data.stats.modules || 0);
        root.find('.stat-users').text(data.stats.users || 0);
        root.find('.stat-posts').text(data.stats.posts || 0);
        root.find('.stat-comments').text(data.stats.pending_comments || 0);

        root.find('.meta-title').html(esc(data.app.title));
        root.find('.meta-env').html(esc(data.app.env));
        root.find('.meta-php').html(esc(data.server.php_version));
        root.find('.meta-date').html(esc(data.server.date));
        root.find('.meta-timezone').html(esc(data.server.timezone));

        var postRows = '';
        $.each(data.recent_posts || [], function(_, item) {
            postRows += '<tr>' +
                '<td>' + esc(item.title) + '</td>' +
                '<td><span class="label label-' + (item.status === 'published' ? 'success' : 'default') + '">' + esc(item.status) + '</span></td>' +
                '<td>' + esc(item.published_at || item.created_at || '-') + '</td>' +
            '</tr>';
        });
        root.find('.table-recent-posts tbody').html(postRows || '<tr><td colspan="3" class="text-center text-muted">Belum ada post</td></tr>');

        var logRows = '';
        $.each(data.recent_logs || [], function(_, item) {
            logRows += '<li><a href="javascript:void(0)">' +
                '<strong>' + esc(item.username || '-') + '</strong><br>' +
                '<small>' + esc(item.module || '-') + ' / ' + esc(item.action || '-') + '</small>' +
                '<span class="recent-log-date">' + esc(item.date || '') + '</span>' +
            '</a></li>';
        });
        root.find('.recent-logs').html(logRows || '<li><a href="javascript:void(0)" class="text-muted">Belum ada aktivitas</a></li>');
    }

    MyApp.ajax(['dashboard', 'view']).done(function(resp) {
        if (resp.success) {
            renderDashboard(resp.result);
        }
    });
}());

//# sourceURL=Dashboard.js