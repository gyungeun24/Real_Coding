<?php

require_once '../config/db.php';

if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인 후 이용 가능한 서비스입니다.'); window.location.href='login.php';</script>";
    exit;
}

$my_cno = trim($_SESSION['user_cno']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_no = isset($_POST['itemno']) ? intval($_POST['itemno']) : 0;
    $seller_cno = isset($_POST['seller']) ? trim($_POST['seller']) : '';
    $req_price = isset($_POST['req_price']) ? intval($_POST['req_price']) : 0;
    $req_message = isset($_POST['req_message']) ? trim($_POST['req_message']) : '';

    if ($item_no <= 0 || empty($seller_cno)) {
        echo "<script>alert('잘못된 접근입니다.'); window.location.href='index.php';</script>";
        exit;
    }

    try {
        $conn->beginTransaction();

        // 1. 이미 등록된 구매 요청 내역이 존재하지 않으면 데이터 삽입
        $req_check = "SELECT COUNT(*) FROM TP202402646.PURCHASEREQ WHERE REQUESTCNO = :my_cno AND CNO = :seller_cno AND ITEMNO = :item_no";
        $rc_stmt = $conn->prepare($req_check);
        $rc_stmt->execute([':my_cno' => $my_cno, ':seller_cno' => $seller_cno, ':item_no' => $item_no]);
        
        if ($rc_stmt->fetchColumn() == 0) {
            $ins_req_sql = "INSERT INTO TP202402646.PURCHASEREQ (REQUESTCNO, CNO, ITEMNO, REQDATETIME, REQPRICE, REQMESSAGE) 
                            VALUES (:my_cno, :seller_cno, :item_no, SYSTIMESTAMP, :req_price, :req_message)";
            $ins_req_stmt = $conn->prepare($ins_req_sql);
            $ins_req_stmt->execute([
                ':my_cno' => $my_cno,
                ':seller_cno' => $seller_cno,
                ':item_no' => $item_no,
                ':req_price' => $req_price,
                ':req_message' => $req_message
            ]);
        }

       // 2. 이미 존재하는 대화방이 있다면 해당 방으로 연결하고, 없으면 신규 개설
        $room_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM WHERE RECEIVECNO = :my_cno AND CNO = :seller_cno AND ITEMNO = :item_no";
        $room_stmt = $conn->prepare($room_sql);
        $room_stmt->execute([':my_cno' => $my_cno, ':seller_cno' => $seller_cno, ':item_no' => $item_no]);
        $room = $room_stmt->fetch(PDO::FETCH_ASSOC);

        if ($room) {
            $room_no = $room['ROOMNO'];
        } else {
            $ins_room_sql = "INSERT INTO TP202402646.CHATROOM (RECEIVECNO, CREATEDATETIME, CNO, ITEMNO) 
                             VALUES (:my_cno, SYSTIMESTAMP, :seller_cno, :item_no)";
            $ins_room_stmt = $conn->prepare($ins_room_sql);
            $ins_room_stmt->execute([':my_cno' => $my_cno, ':seller_cno' => $seller_cno, ':item_no' => $item_no]);

            $find_room_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM WHERE RECEIVECNO = :my_cno AND CNO = :seller_cno AND ITEMNO = :item_no";
            $find_room_stmt = $conn->prepare($find_room_sql);
            $find_room_stmt->execute([':my_cno' => $my_cno, ':seller_cno' => $seller_cno, ':item_no' => $item_no]);
            $new_room = $find_room_stmt->fetch(PDO::FETCH_ASSOC);
            $room_no = $new_room['ROOMNO'];
            
            // 대화방 개설과 함께 가격 제안 내용을 대화창 내부의 첫 메시지로 자동 추가
            $ins_msg_sql = "INSERT INTO TP202402646.MESSAGE (ROOMNO, SENDER, CONTENT, SENTDATETIME, ISREAD)
                            VALUES (:room_no, 'B', :content, SYSTIMESTAMP, 'N')";
            $ins_msg_stmt = $conn->prepare($ins_msg_sql);
            $ins_msg_stmt->execute([':room_no' => $room_no, ':content' => "⭐ [구매요청] 제안금액: ".number_format($req_price)."원\n\n".$req_message]);
        }

        $conn->commit();
        header("Location: chat.php?room_no=" . $room_no);
        exit;

    } catch (Exception $e) {
        if ($conn->inTransaction()) { $conn->rollBack(); }
        die("구매 요청 처리 실패: " . $e->getMessage());
    }
}