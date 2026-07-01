<?php
// config/db.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$db_host = getenv("DB_HOST") ?: "localhost";
$db_port = getenv("DB_PORT") ?: "1521";
$db_sid  = getenv("DB_SID") ?: "xe";
$db_user = getenv("DB_USER") ?: "TP202402646";
$db_pass = getenv("DB_PASSWORD") ?: "050204";

$tns = "(DESCRIPTION = (ADDRESS_LIST = (ADDRESS = (PROTOCOL = TCP)(HOST = $db_host)(PORT = $db_port))) (CONNECT_DATA = (SERVICE_NAME = $db_sid)))";

try {
    $conn = new PDO("oci:dbname=" . $tns . ";charset=UTF8", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // [가상 스케줄러 로직] 48시간 이상 예약 상태로 멈춰있는 매물 자동 원복 처리
    // 1. 기간 만료된 예약 매물의 기존 구매 요청 내역 삭제
    $auto_delete_req_sql = "DELETE FROM TP202402646.PURCHASEREQ 
                            WHERE (CNO, ITEMNO) IN (
                                SELECT CNO, ITEMNO FROM TP202402646.ITEM 
                                WHERE SELLSTATUS = '예약 중' AND RESDATETIME < SYSTIMESTAMP - 2
                            )";
    $conn->exec($auto_delete_req_sql);

    // 2. 해당 물건의 상태를 '판매 중'으로 복구
    $auto_rollback_sql = "UPDATE TP202402646.ITEM 
                          SET SELLSTATUS = '판매 중', RESDATETIME = NULL 
                          WHERE SELLSTATUS = '예약 중' 
                            AND RESDATETIME < SYSTIMESTAMP - 2";
    $conn->exec($auto_rollback_sql);

} catch (PDOException $e) {
    die("데이터베이스 연결 및 가상 스케줄러 실행 실패: " . $e->getMessage());
}
?>