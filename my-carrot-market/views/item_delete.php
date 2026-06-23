<?php

session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_cno'])) { 
    echo "<script>alert('로그인 후 이용 가능합니다.'); location.href='login.php';</script>";
    exit; 
}

$my_cno = trim($_SESSION['user_cno']);
$seller_cno = isset($_GET['cno']) ? trim($_GET['cno']) : '';
$item_no = isset($_GET['itemno']) ? intval($_GET['itemno']) : 0;

if ($my_cno !== $seller_cno || $item_no <= 0) {
    echo "<script>alert('삭제 권한이 없습니다.'); location.href='index.php';</script>";
    exit;
}

try {
    $conn->beginTransaction();

    // 외래키(FK) 제약조건에 따른 종속성 해결을 위해 자식 테이블(메시지, 채팅방, 구매요청) 데이터를 선제적 삭제
    // 1. 해당 매물 관련 대화방들의 모든 대화 메시지 삭제
    $del_msg = "DELETE FROM TP202402646.MESSAGE 
                WHERE ROOMNO IN (SELECT ROOMNO FROM TP202402646.CHATROOM WHERE CNO = :cno AND ITEMNO = :itemno)";
    $stmt1 = $conn->prepare($del_msg);
    $stmt1->execute([':cno' => $my_cno, ':itemno' => $item_no]);

    // 2. 해당 매물 관련 개설된 전체 채팅방 메타 정보 삭제
    $del_room = "DELETE FROM TP202402646.CHATROOM WHERE CNO = :cno AND ITEMNO = :itemno";
    $stmt2 = $conn->prepare($del_room);
    $stmt2->execute([':cno' => $my_cno, ':itemno' => $item_no]);

    // 3. 상품에 걸려 있던 유저들의 구매 제안 요청 내역 삭제
    $del_req = "DELETE FROM TP202402646.PURCHASEREQ WHERE CNO = :cno AND ITEMNO = :itemno";
    $stmt3 = $conn->prepare($del_req);
    $stmt3->execute([':cno' => $my_cno, ':itemno' => $item_no]);

    // 4. 부모 데이터인 메인 상품 레코드 삭제
    $del_item = "DELETE FROM TP202402646.ITEM WHERE CNO = :cno AND ITEMNO = :itemno";
    $stmt4 = $conn->prepare($del_item);
    $stmt4->execute([':cno' => $my_cno, ':itemno' => $item_no]);

    $conn->commit();
    echo "<script>alert('상품과 관련된 모든 데이터 및 사진이 안전하게 완파되었습니다.'); location.href='index.php';</script>";
    exit;
} catch (Exception $e) {
    $conn->rollBack();
    die("오라클 삭제 트랜잭션 에러 발생: " . $e->getMessage());
}
?>