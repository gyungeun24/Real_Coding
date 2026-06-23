<?php
// action/accept_request.php
require_once '../config/db.php';
session_start();

// POST 파라미터 수집 및 세션 내 판매자 식별자 확인
$request_no = isset($_POST['request_no']) ? intval($_POST['request_no']) : null;
$seller_cno = isset($_SESSION['user_cno']) ? trim($_SESSION['user_cno']) : null; // 로그인한 판매자 식별자

if (!$request_no || !$seller_cno) {
    die("잘못된 요청이거나 세션이 만료되었습니다.");
}

try {
    // 트랜잭션 시작 (상품 상태 변경, 채팅방 개설, 구매요청 삭제 일괄 처리)
    $conn->beginTransaction();

    // 1. 수락 대상 구매요청 정보 및 연관된 상품 상세 정보(글 제목, 가격 등) 조회
    $req_sql = "SELECT r.REQ_TEXT, r.REQ_PRICE, r.BUYER_CNO, r.ITEMNO, i.TITLE, i.CNO AS SELLER_CNO
                FROM TP202402646.BUY_REQUEST r
                JOIN TP202402646.ITEM i ON r.ITEMNO = i.ITEMNO
                WHERE r.REQUEST_NO = :request_no";
    
    $stmt = $conn->prepare($req_sql);
    $stmt->execute([':request_no' => $request_no]);
    $request_data = $stmt->fetch();

    if (!$request_data) {
        throw new Exception("존재하지 않는 구매요청입니다.");
    }

    $buyer_cno   = trim($request_data['BUYER_CNO']);
    $item_no     = intval($request_data['ITEMNO']);
    $item_title  = $request_data['TITLE'];
    $req_text    = $request_data['REQ_TEXT'];                  // 구매자가 작성한 요청 글
    $req_price   = number_format($request_data['REQ_PRICE']);  // 구매자가 제안한 가격

    // 2. 해당 상품(ITEM)의 판매 상태를 '예약 중'으로 업데이트
    $update_item_sql = "UPDATE TP202402646.ITEM 
                        SET SELLSTATUS = '예약 중' 
                        WHERE ITEMNO = :itemno AND TRIM(CNO) = TRIM(:seller)";
    $stmt = $conn->prepare($update_item_sql);
    $stmt->execute([':itemno' => $item_no, ':seller' => $seller_cno]);


    // 3. 해당 구매자와 이미 개설된 대화방이 있는지 검증 후, 없으면 신규 채팅방 개설
    $check_room_sql = "SELECT ROOM_NO FROM TP202402646.CHAT_ROOM 
                       WHERE ITEMNO = :itemno AND TRIM(BUYER_CNO) = TRIM(:buyer)";
    $stmt = $conn->prepare($check_room_sql);
    $stmt->execute([':itemno' => $item_no, ':buyer' => $buyer_cno]);
    $current_room = $stmt->fetch();

    if ($current_room) {
        $active_room_no = $current_room['ROOM_NO'];
    } else {
        // 채팅방이 없다면 신규 생성하여 구매자에게도 방이 열리도록 처리
        $create_room_sql = "INSERT INTO TP202402646.CHAT_ROOM (ITEMNO, BUYER_CNO, SELLER_CNO, REG_DATE) 
                            VALUES (:itemno, :buyer, :seller, SYSDATE)";
        $stmt = $conn->prepare($create_room_sql);
        $stmt->execute([':itemno' => $item_no, ':buyer' => $buyer_cno, ':seller' => $seller_cno]);
        
        // 오라클 환경 사정에 맞는 ROOM_NO 시퀀스 혹은 생성 ID 확보
        $active_room_no = $conn->lastInsertId(); 
    }


    // 4. 수락된 대화방에 제안 가격 및 메시지 정보를 안내용 시스템 첫 메시지로 적재
    $chat_message = "📢 구매요청이 승낙되었습니다!\n"
                  . "▪️ 상품명: {$item_title}\n"
                  . "▪️ 제시 가격: {$req_price}원\n"
                  . "▪️ 요청 메시지: \"{$req_text}\"";

    $insert_msg_sql = "INSERT INTO TP202402646.CHAT_MESSAGE (ROOM_NO, SENDER_CNO, MESSAGE_TEXT, SEND_DATETIME, IS_READ) 
                       VALUES (:room_no, :sender, :msg, SYSDATE, 0)";
    $stmt = $conn->prepare($insert_msg_sql);
    $stmt->execute([
        ':room_no' => $active_room_no,
        ':sender'  => $seller_cno, // 판매자가 첫 메시지를 전송한 형태로 바인딩
        ':msg'     => $chat_message
    ]);


    // 5. 동일 상품에 대해 대화 중이던 '다른 구매자들의 대화방' 목록 추출 (수락 대상자 제외)
    $other_rooms_sql = "SELECT ROOM_NO FROM TP202402646.CHAT_ROOM 
                        WHERE ITEMNO = :itemno AND TRIM(BUYER_CNO) != TRIM(:target_buyer)";
    $stmt = $conn->prepare($other_rooms_sql);
    $stmt->execute([':itemno' => $item_no, ':target_buyer' => $buyer_cno]);
    $other_rooms = $stmt->fetchAll();


    // 6. 탈락한 다른 구매자들의 대화방에 거래 진행 중 알림 메시지 일괄 발송
    if (!empty($other_rooms)) {
        $auto_reject_message = "📢 안내: 판매자가 다른 구매자와 예약(거래)을 진행 중입니다. 현재 거래가 취소되거나 변동이 생길 경우 다시 안내해 드리겠습니다.";
        
        $reject_msg_sql = "INSERT INTO TP202402646.CHAT_MESSAGE (ROOM_NO, SENDER_CNO, MESSAGE_TEXT, SEND_DATETIME, IS_READ) 
                           VALUES (:room_no, 'SYSTEM', :msg, SYSDATE, 0)";
        $msg_stmt = $conn->prepare($reject_msg_sql);

        foreach ($other_rooms as $room) {
            $msg_stmt->execute([
                ':room_no' => $room['ROOM_NO'],
                ':msg'     => $auto_reject_message
            ]);
        }
    }


    // 7. 예약이 확정되었으므로 해당 상품에 접수되어 있던 모든 구매요청 내역 일괄 삭제
    $delete_requests_sql = "DELETE FROM TP202402646.BUY_REQUEST 
                            WHERE ITEMNO = :itemno";
    $stmt = $conn->prepare($delete_requests_sql);
    $stmt->execute([':itemno' => $item_no]);


   // 전체 비즈니스 로직 정상 종료 시 커밋 확정
    $conn->commit();
    
    // 수락 완료 후 매핑된 확정 채팅방 화면으로 리다이렉트
    header("Location: ../views/chat_room.php?room_no=" . $active_room_no);
    exit;

} catch (Exception $e) {
    // 하나라도 실패 시 전체 롤백 처리
    $conn->rollBack();
    die("구매 승낙 및 자동 거래 차단 처리 중 시스템 오류가 발생했습니다: " . $e->getMessage());
}