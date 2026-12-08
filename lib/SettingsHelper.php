<?php
/**
 * Helper untuk membaca konfigurasi dari tabel Settings
 * Dengan caching untuk performa
 */
class SettingsHelper {
    private static $cache = [];

    /**
     * Ambil nilai setting dari database
     * @param string $key Nama setting
     * @param string $default Nilai default jika tidak ditemukan
     * @return string
     */
    public static function get($key, $default = '') {
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        try {
            require_once dirname(__FILE__).'/server/class.os.php';
            $os = new Os();

            $sql = "SELECT nilai_setting FROM settings WHERE nama_setting = :key LIMIT 1";
            $stmt = $os->conn->prepare($sql);
            $stmt->execute([':key' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $value = $row ? $row['nilai_setting'] : $default;
            self::$cache[$key] = $value;
            return $value;
        } catch (Exception $e) {
            return $default;
        }
    }

    /**
     * Ambil setting integer dengan batas minimal.
     * @param string $key Nama setting
     * @param int $default Nilai default jika kosong/tidak valid
     * @param int $min Nilai minimal yang diterima
     * @return int
     */
    public static function getInt($key, $default = 0, $min = 0) {
        $value = self::get($key, (string)$default);
        if (!is_numeric($value)) {
            return (int)$default;
        }

        $value = (int)$value;
        return $value < $min ? (int)$default : $value;
    }

    public static function getSessionIdleTimeoutMinutes() {
        return self::getInt('session_idle_timeout_minutes', 90, 1);
    }

    public static function getSessionIdleTimeoutSqlInterval() {
        $minutes = self::getSessionIdleTimeoutMinutes();
        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;
        return sprintf('%d:%02d', $hours, $remainingMinutes);
    }

    public static function isPublicFrontEnabled()
    {
        $val = self::get('public_front_enabled', '1');
        return in_array(strtolower((string)$val), array('1', 'true', 'on', 'yes'), true);
    }

    public static function isDeveloperModeEnabled()
    {
        $val = self::get('developer_mode_enabled', '1');
        return in_array(strtolower((string)$val), array('1', 'true', 'on', 'yes'), true);
    }

    public static function isCaptchaEnabled()
    {
        $val = self::get('captcha_enabled', '0');
        return in_array(strtolower((string)$val), array('1', 'true', 'on', 'yes'), true);
    }

    /**
     * Ambil seluruh konfigurasi captcha sekaligus
     * @return array
     */
    public static function getCaptchaConfig() {
        return [
            'provider' => self::get('captcha_provider', 'math'),
            'enabled' => in_array(strtolower((string)self::get('captcha_enabled', '0')), ['1', 'true', 'on', 'yes'], true),
            'site_key' => self::get('captcha_site_key', ''),
            'secret_key' => self::get('captcha_secret_key', '')
        ];
    }

    /**
     * Ambil seluruh konfigurasi upload file sekaligus
     * @return array
     */
    public static function getFileUploadConfig() {
        $maxSize = self::get('max_upload_size', '');
        if ($maxSize === '') {
            $maxSize = self::get('max_file_size', '2048');
            if ((int)$maxSize < 10000) {
                $maxSize = (int)$maxSize * 1024;
            }
        }

        return [
            'allowed_file_types'  => self::get('allowed_file_types', 'pdf,doc,docx'),
            'allowed_photo_types' => self::get('allowed_photo_types', 'jpg,jpeg,png'),
            'max_file_size'       => (int) $maxSize
        ];
    }

    /**
     * Validasi file upload berdasarkan config Settings
     * @param array  $file  Data dari $_FILES['...']
     * @param string $type  'foto' atau 'file'
     * @return array ['success' => bool, 'msg' => string]
     */
    public static function validateFileUpload($file, $type = 'file') {
        $ekstensi   = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $fileSizeKB = $file['size'] / 1024;
        $config     = self::getFileUploadConfig();

        $allowedTypes = $type === 'foto'
            ? $config['allowed_photo_types']
            : $config['allowed_file_types'];

        $allowedArr = array_map('trim', explode(',', str_replace('.', '', $allowedTypes)));

        if (!in_array($ekstensi, $allowedArr)) {
            return [
                'success' => false,
                'msg'     => 'Tipe file tidak diizinkan. Hanya: ' . $allowedTypes
            ];
        }

        if ($fileSizeKB > $config['max_file_size']) {
            return [
                'success' => false,
                'msg'     => 'Ukuran file melebihi batas ' . $config['max_file_size'] . ' KB'
            ];
        }

        return ['success' => true, 'msg' => 'File valid'];
    }

    /**
     * Validasi reCAPTCHA di server
     * @param string $response Token dari g-recaptcha-response
     * @return array ['success' => bool, 'msg' => string]
     */
    public static function validateRecaptcha($response) {
        if (empty($response)) {
            return ['success' => false, 'msg' => 'Harap selesaikan verifikasi reCAPTCHA'];
        }

        $config = self::getCaptchaConfig();
        $secret = $config['secret_key'];

        if (empty($secret)) {
            return ['success' => false, 'msg' => 'Secret key reCAPTCHA belum diatur'];
        }

        $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
        $data = [
            'secret' => $secret,
            'response' => $response,
            'remoteip' => $_SERVER['REMOTE_ADDR']
        ];

        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data)
            ]
        ];

        $context = stream_context_create($options);
        $verify = @file_get_contents($verifyUrl, false, $context);

        if ($verify === false) {
            return ['success' => false, 'msg' => 'Tidak dapat terhubung ke server reCAPTCHA'];
        }

        $result = json_decode($verify);

        if (!$result->success) {
            $errors = isset($result->{'error-codes'}) ? $result->{'error-codes'} : [];
            return ['success' => false, 'msg' => 'Verifikasi reCAPTCHA gagal: ' . implode(', ', $errors)];
        }

        return ['success' => true, 'msg' => 'reCAPTCHA valid'];
    }
}
