<?php
date_default_timezone_set('Asia/Jakarta');

class Dashboard extends Database
{
    function __construct()
    {
        parent::__construct();
    }

    public function dashboard_view()
    {
        $data = array(
            'app' => array(
                'name' => defined('APP_NAME') ? APP_NAME : 'basefw',
                'title' => $this->plainTitle(defined('APP_TITLE') ? APP_TITLE : 'BASEFW'),
                'version' => $this->get('app_version', '1.0.0'),
                'env' => $this->get('app_env', 'local'),
            ),
            'stats' => array(
                'modules' => (int)$this->dbFwGetValue('SELECT COUNT(*) FROM modules WHERE active=1'),
                'users' => (int)$this->dbFwGetValue('SELECT COUNT(*) FROM users WHERE active=1'),
                'posts' => $this->safeCount('posts', "status='published'"),
                'pending_comments' => $this->safeCount('post_comments', "status='pending'"),
            ),
            'recent_posts' => $this->recentPosts(),
            'recent_logs' => $this->recentLogs(),
            'server' => array(
                'php_version' => PHP_VERSION,
                'date' => date('Y-m-d H:i:s'),
                'timezone' => date_default_timezone_get(),
            ),
        );

        echo json_encode(array('success' => true, 'result' => $data));
    }

    private function plainTitle($title)
    {
        $title = str_ireplace(array('<br>', '<br/>', '<br />'), ' ', $title);
        return trim(preg_replace('/\s+/', ' ', strip_tags($title)));
    }
    private function safeCount($table, $where = '')
    {
        try {
            $sql = 'SELECT COUNT(*) FROM ' . $table;
            if ($where !== '') {
                $sql .= ' WHERE ' . $where;
            }
            return (int)$this->dbFwGetValue($sql);
        } catch (Exception $e) {
            return 0;
        }
    }

    private function recentPosts()
    {
        try {
            $stmt = $this->dbFw->prepare("SELECT title, status, created_at, published_at FROM posts ORDER BY created_at DESC LIMIT 5");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return array();
        }
    }

    private function recentLogs()
    {
        try {
            $stmt = $this->dbFw->prepare("SELECT username, module, action, date FROM log_activity ORDER BY date DESC LIMIT 5");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return array();
        }
    }
}