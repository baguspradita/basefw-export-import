<?php
/**
 * CLI Runner to install Data Pilah Stored Functions into basefw-og
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

require_once dirname(__DIR__) . '/lib/server/config.php';

$dsn = DB_FW_DRIVER . ':dbname=' . DB_FW_NAME . ';host=' . DB_FW_HOST;
$pdo = new PDO($dsn, DB_FW_USER, DB_FW_PASSWORD, array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
));

echo "Installing MySQL Stored Functions for Data Pilah into " . DB_FW_NAME . "...\n";

$sqlFunc1 = <<<'SQL'
DROP FUNCTION IF EXISTS `getCellValue`
SQL;
$pdo->exec($sqlFunc1);

$sqlFunc1Create = <<<'SQL'
CREATE FUNCTION `getCellValue`(`ptahun` INT, `pkode_data_pilah` VARCHAR(255), `pkode_kolom` VARCHAR(255), `pkode_baris` VARCHAR(255)) RETURNS double
BEGIN
    DECLARE hasil DOUBLE;
    SELECT tc.val INTO hasil FROM data_pilah_cell tc
    WHERE tc.tahun = ptahun
      AND tc.kode_baris = pkode_baris COLLATE utf8mb4_unicode_ci
      AND tc.kode_kolom = pkode_kolom COLLATE utf8mb4_unicode_ci;
    RETURN hasil;
END
SQL;
$pdo->exec($sqlFunc1Create);
echo " [OK] Function `getCellValue` installed.\n";

$sqlFunc2 = <<<'SQL'
DROP FUNCTION IF EXISTS `genQueryDataPilah`
SQL;
$pdo->exec($sqlFunc2);

$sqlFunc2Create = <<<'SQL'
CREATE FUNCTION `genQueryDataPilah`(`pkode_data_pilah` VARCHAR(255),
    `ptahun_awal` INT,
    `ptahun_akhir` INT
) RETURNS text CHARSET utf8mb4 COLLATE utf8mb4_unicode_ci
BEGIN
    DECLARE vkode_kolom VARCHAR(255);
    DECLARE vkolom_alias VARCHAR(255);
    DECLARE vheader_kolom VARCHAR(255);
    DECLARE vnama_kolom VARCHAR(255);
    DECLARE vtahun INT;
    DECLARE finished INT DEFAULT 0;
    DECLARE vsqlKolom TEXT;

    DECLARE cur CURSOR FOR
        SELECT kode_kolom, header_kolom, nama_kolom
        FROM data_pilah_kolom
        WHERE aktif = 1 AND kode_data_pilah = pkode_data_pilah COLLATE utf8mb4_unicode_ci
        ORDER BY kode_kolom;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished = 1;

    SET vsqlKolom = '';
    SET vtahun = ptahun_awal;

    WHILE vtahun <= ptahun_akhir DO
        SET finished = 0;
        OPEN cur;
        get_kolom: LOOP
            FETCH cur INTO vkode_kolom, vheader_kolom, vnama_kolom;
            IF finished = 1 THEN
                LEAVE get_kolom;
            END IF;
            SET vkolom_alias = LOWER(CONCAT(REPLACE(vkode_kolom, '.', '_'), '_', vtahun));
            SET vsqlKolom = CONCAT(vsqlKolom,
                ', getCellValue(', vtahun, ', ''', pkode_data_pilah, ''', ''', vkode_kolom, ''', tb.kode_baris) AS ',
                REPLACE(vkolom_alias, ' ', ''));
        END LOOP get_kolom;
        CLOSE cur;
        SET vtahun = vtahun + 1;
    END WHILE;

    SET vsqlKolom = IFNULL(vsqlKolom, '-');
    
    RETURN CONCAT(
        'SELECT tb.kode_data_pilah, tb.kode_baris, tb.nama_baris ', vsqlKolom,
        ' FROM data_pilah_baris tb WHERE tb.kode_data_pilah = ''', pkode_data_pilah,
        ''' COLLATE utf8mb4_unicode_ci ORDER BY IFNULL(tb.kapanewon_id, 0) ASC, tb.kode_baris ASC'
    );
END
SQL;
$pdo->exec($sqlFunc2Create);
echo " [OK] Function `genQueryDataPilah` installed.\n";
echo "Done!\n";
