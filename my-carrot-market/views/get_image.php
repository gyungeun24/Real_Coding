<?php

require_once '../config/db.php';


// 버퍼 출력 충돌 및 템플릿 코드 포함 방지를 위한 사전 버퍼 청소 처리
if (ob_get_level()) {
    ob_end_clean();
}
ob_start();

$seller_cno = isset($_GET['cno']) ? trim($_GET['cno']) : '';
$item_no    = isset($_GET['itemno']) ? intval($_GET['itemno']) : 0;
$pic_num    = isset($_GET['pic']) ? intval($_GET['pic']) : 1; 

if ($pic_num < 1 || $pic_num > 3) { $pic_num = 1; }

if (!empty($seller_cno) && $item_no > 0) {

    try {
        // BLOB 데이터 로드를 위해 정석 Easy Connect 포맷으로 오라클 커넥션 별도 생성
        $oci_conn = oci_connect($db_user, $db_pass, "$db_host:$db_port/$db_sid", 'UTF8');
        
        $sql = "SELECT PIC{$pic_num} AS BLOB_DATA FROM TP202402646.ITEM WHERE TRIM(CNO) = TRIM(:cno) AND ITEMNO = :itemno";
        $stmt = oci_parse($oci_conn, $sql);
        
        oci_bind_by_name($stmt, ':cno', $seller_cno);
        oci_bind_by_name($stmt, ':itemno', $item_no);
        oci_execute($stmt, OCI_DEFAULT);
        
        $rs = oci_fetch_array($stmt, OCI_ASSOC);
        
        // 대상 데이터가 유효한 LOB 오브젝트 인터페이스인 경우 이미지 바이너리 데이터 직접 출력
        if ($rs && isset($rs["BLOB_DATA"]) && is_object($rs["BLOB_DATA"])) {
            ob_clean();
            header("Content-Type: image/jpeg");
            header("Content-Transfer-Encoding: binary");
            echo $rs["BLOB_DATA"]->load();
            oci_free_statement($stmt);
            oci_close($oci_conn);
            exit;
        }
        
        oci_free_statement($stmt);
        oci_close($oci_conn);
    } catch (Exception $e) {
        // 예외 발생 시 하단의 기본 투명 이미지 대체 구문으로 안내
    }
}

// 등록된 사진이 없거나 로드 실패 시 응답 서브밋을 위한 기본 1x1 투명 PNG 데이터 출력
ob_clean();
header("Content-Type: image/png");
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
exit;
?>