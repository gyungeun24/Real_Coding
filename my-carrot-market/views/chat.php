<?php

session_start();
require_once '../config/db.php';

//로그인 상태 체크
if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인 후 이용 가능한 서비스입니다.'); window.location.href='login.php';</script>";
    exit;
}

$my_cno = trim($_SESSION['user_cno']); 
$active_room_no = isset($_GET['room_no']) ? intval($_GET['room_no']) : 0; 
$view_mode = isset($_GET['view']) ? trim($_GET['view']) : 'chat'; 

//일반 대화방 내부에서 메시지 전송 요청 처리
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_message'])) {
    $room_no = intval($_POST['room_no']);
    $content = trim($_POST['content']);

    if ($room_no > 0 && !empty($content)) {
        try {
            // 현재 대화방의 판매자/구매자 정보를 가져와서 발신자 유형 판별
            $room_auth_sql = "SELECT TRIM(CNO) AS SELLER_CNO, TRIM(RECEIVECNO) AS BUYER_CNO 
                              FROM TP202402646.CHATROOM WHERE ROOMNO = :room_no";
            $auth_stmt = $conn->prepare($room_auth_sql);
            $auth_stmt->execute([':room_no' => $room_no]);
            $room_auth = $auth_stmt->fetch(PDO::FETCH_ASSOC);

            if ($room_auth) {
                // 내가 판매자면 'S', 구매자면 'B'
                $sender_type = ($room_auth['SELLER_CNO'] === $my_cno) ? 'S' : 'B';

                // 신규 메시지 추가 (읽음 여부는 기본값 'N')
                $ins_msg_sql = "INSERT INTO TP202402646.MESSAGE (ROOMNO, SENDER, CONTENT, SENTDATETIME, ISREAD) 
                                VALUES (:room_no, :sender, :content, SYSTIMESTAMP, 'N')";
                $ins_msg_stmt = $conn->prepare($ins_msg_sql);
                $ins_msg_stmt->execute([
                    ':room_no' => $room_no,
                    ':sender'  => $sender_type,
                    ':content' => $content
                ]);
                
                // 전송 후 보고 있던 채팅방 화면으로 새로고침
                header("Location: chat.php?room_no=" . $room_no . "&view=chat");
                exit;
            }
        } catch (Exception $e) {
            die("메시지 전송 오류: " . $e->getMessage());
        }
    }
}


// [구매요청 수락] 버튼 클릭 시: 단순히 채팅방만 개설 (상품은 여전히 판매중)

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_create_chat'])) {
    $target_item_no = intval($_POST['itemno']);
    $buyer_cno = trim($_POST['buyer_cno']);
    $req_price = intval($_POST['req_price']);
    $req_message = trim($_POST['req_message']);

    try {
        $conn->beginTransaction();

        // 기존에 개설된 동일 구매자와의 대화방이 있는지 검증
        $room_check_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM 
                           WHERE TRIM(CNO) = :my_cno AND TRIM(RECEIVECNO) = :buyer_cno AND ITEMNO = :itemno";
        $stmt_check = $conn->prepare($room_check_sql);
        $stmt_check->execute([':my_cno' => $my_cno, ':buyer_cno' => $buyer_cno, ':itemno' => $target_item_no]);
        $existing_room = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if ($existing_room) {
            $room_no = $existing_room['ROOMNO'];
        } else {

            // 대화방이 존재하지 않는 경우 새로 개설
            $ins_room_sql = "INSERT INTO TP202402646.CHATROOM (RECEIVECNO, CREATEDATETIME, CNO, ITEMNO) 
                             VALUES (:buyer_cno, SYSTIMESTAMP, :my_cno, :target_item_no)";
            $ins_room_stmt = $conn->prepare($ins_room_sql);
            $ins_room_stmt->execute([':buyer_cno' => $buyer_cno, ':my_cno' => $my_cno, ':target_item_no' => $target_item_no]);

            // 생성된 대화방 번호 조회
            $find_room_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM 
                              WHERE TRIM(CNO) = :my_cno AND TRIM(RECEIVECNO) = :buyer_cno AND ITEMNO = :itemno";
            $find_room_stmt = $conn->prepare($find_room_sql);
            $find_room_stmt->execute([':my_cno' => $my_cno, ':buyer_cno' => $buyer_cno, ':itemno' => $target_item_no]);
            $new_room = $find_room_stmt->fetch(PDO::FETCH_ASSOC);
            $room_no = $new_room['ROOMNO'];


            // 구매 제안 금액 및 메시지 정보를 대화방 첫 메시지로 바인딩
            $ins_msg_sql = "INSERT INTO TP202402646.MESSAGE (ROOMNO, SENDER, CONTENT, SENTDATETIME, ISREAD)
                            VALUES (:room_no, 'B', :content, SYSTIMESTAMP, 'N')";
            $ins_msg_stmt = $conn->prepare($ins_msg_sql);
            $ins_msg_stmt->execute([
                ':room_no' => $room_no, 
                ':content' => "⭐ [구매요청 수락됨] 제안금액: ".number_format($req_price)."원\n\n".$req_message
            ]);
        }

        $conn->commit();
        echo "<script>alert('구매 요청을 수락하여 대화방이 생성되었습니다.'); window.location.href='chat.php?room_no=".$room_no."&view=chat';</script>";
        exit;
    } catch (Exception $e) {
        $conn->rollBack();
        die("채팅방 생성 오류: " . $e->getMessage());
    }
}

//  대화창에서 [지금 예약중 전환] 클릭 시: 물품 상태 변경 및 타 요청 내역 삭제
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_accept_request'])) {
    $target_item_cno = trim($_POST['item_cno']);
    $target_item_no = intval($_POST['itemno']);
    $redirect_room = intval($_POST['room_no']);

    if ($target_item_cno === $my_cno) { 
        try {
            $conn->beginTransaction();

            // 상품 테이블의 상태를 '예약 중'으로 업데이트하고 시간 기록
            $update_item_sql = "UPDATE TP202402646.ITEM 
                                SET SELLSTATUS = '예약 중', RESDATETIME = SYSTIMESTAMP 
                                WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
            $stmt1 = $conn->prepare($update_item_sql);
            $stmt1->execute([':cno' => $target_item_cno, ':itemno' => $target_item_no]);

            // 동일 상품으로 개설된 다른 구매자들과의 대화방 목록 추출
            $other_rooms_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM 
                                WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno AND ROOMNO != :current_room";
            $stmt_rooms = $conn->prepare($other_rooms_sql);
            $stmt_rooms->execute([':cno' => $target_item_cno, ':itemno' => $target_item_no, ':current_room' => $redirect_room]);
            $other_rooms = $stmt_rooms->fetchAll(PDO::FETCH_ASSOC);


            // 다른 구매자들의 대화방에 예약 진행 안내 시스템 메시지 일괄 발송
            if (!empty($other_rooms)) {
                $auto_reject_message = "판매자가 다른 구매자와 거래를 진행 중입니다.\n거래가 취소될 경우 다시 요청하실 수 있습니다.";
                $reject_msg_sql = "INSERT INTO TP202402646.MESSAGE (ROOMNO, SENDER, CONTENT, SENTDATETIME, ISREAD) 
                                   VALUES (:room_no, 'S', :msg, SYSTIMESTAMP, 'N')";
                $msg_stmt = $conn->prepare($reject_msg_sql);
                foreach ($other_rooms as $room) {
                    $msg_stmt->execute([':room_no' => $room['ROOMNO'], ':msg' => $auto_reject_message]);
                }
            }
            
            // [수정된 코드] 현재 채팅방의 구매자(B)를 제외하고 나머지 요청(C)만 삭제하도록 변경
            // 예약이 확정되었으므로 현재 거래 중인 구매자(B)를 제외한 다른 회원들의 구매 요청 내역들만 파기
            $delete_other_reqs = "DELETE FROM TP202402646.PURCHASEREQ 
                                  WHERE TRIM(CNO) = :cno 
                                    AND ITEMNO = :itemno 
                                    AND TRIM(REQUESTCNO) NOT IN (
                                        SELECT TRIM(RECEIVECNO) 
                                        FROM TP202402646.CHATROOM 
                                        WHERE ROOMNO = :room_no
                                    )"; 
            $stmt2 = $conn->prepare($delete_other_reqs);
            $stmt2->execute([
                ':cno'     => $target_item_cno, 
                ':itemno'  => $target_item_no,
                ':room_no' => $redirect_room // 현재 활성화된 방 번호를 바인딩하여 구매자 식별
            ]);

            $conn->commit();
            echo "<script>alert('商品이 [예약 중]으로 변경되었으며, 다른 구매 요청들이 요청함에서 삭제되었습니다.'); window.location.href='chat.php?room_no=".$redirect_room."&view=chat';</script>";
            exit;
        } catch (Exception $e) {
            $conn->rollBack();
            die("예약 전환 처리 오류: " . $e->getMessage());
        }
    }
}

// 대화창에서 [거래 완료 완료하기] 클릭 시: 판매 마감 및 최종 단가 기록
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_complete_trade'])) {
    $target_item_cno = trim($_POST['item_cno']);
    $target_item_no = intval($_POST['itemno']);
    $redirect_room = intval($_POST['room_no']);
    $final_price = isset($_POST['final_price']) ? intval($_POST['final_price']) : 0;

    if ($target_item_cno === $my_cno) {
        try {
            $conn->beginTransaction();

            // 상품 상태를 '거래 완료'로 업데이트하고 최종 협의된 금액을 FINALPRICE에 반영
            $update_complete_sql = "UPDATE TP202402646.ITEM 
                                    SET SELLSTATUS = '거래 완료', FINALPRICE = :final_price 
                                    WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
            $stmt_comp = $conn->prepare($update_complete_sql);
            $stmt_comp->execute([
                ':cno'         => $target_item_cno, 
                ':itemno'      => $target_item_no,
                ':final_price' => $final_price
            ]);

            // 채팅방 내에 시스템 종료 안내 메시지 자동 작성
            $system_msg = " 거래가 정상적으로 완료되었습니다!\n 최종 거래 금액: " . number_format($final_price) . "원\n이웃과의 따뜻한 거래를 만들어주셔서 감사합니다.";
            $ins_sys_sql = "INSERT INTO TP202402646.MESSAGE (ROOMNO, SENDER, CONTENT, SENTDATETIME, ISREAD) 
                            VALUES (:room_no, 'S', :msg, SYSTIMESTAMP, 'N')";
            $stmt_sys_msg = $conn->prepare($ins_sys_sql);
            $stmt_sys_msg->execute([':room_no' => $redirect_room, ':msg' => $system_msg]);

            $conn->commit();
            echo "<script>alert('성공적으로 거래가 완료되었습니다. (최종 금액: " . number_format($final_price) . "원)'); window.location.href='chat.php?room_no=".$redirect_room."&view=chat';</script>";
            exit;
        } catch (Exception $e) {
            $conn->rollBack();
            die("거래 완료 처리 오류: " . $e->getMessage());
        }
    }
}

// 채팅 목록을 불러오기 전에 "현재 입장하는 방의 안읽은 메시지"를 먼저 읽음 처리합니다.
if ($active_room_no > 0 && $view_mode === 'chat') {
    try {
        $room_auth_sql = "SELECT TRIM(CNO) AS SELLER_CNO, TRIM(RECEIVECNO) AS BUYER_CNO FROM TP202402646.CHATROOM WHERE ROOMNO = :room_no";
        $auth_stmt = $conn->prepare($room_auth_sql);
        $auth_stmt->execute([':room_no' => $active_room_no]);
        $room_auth = $auth_stmt->fetch(PDO::FETCH_ASSOC);

        if ($room_auth) {
            $my_sender_type = ($room_auth['SELLER_CNO'] === $my_cno) ? 'S' : 'B';
            $partner_sender_type = ($my_sender_type === 'S') ? 'B' : 'S';

            $update_read_sql = "UPDATE TP202402646.MESSAGE SET ISREAD = 'Y' WHERE ROOMNO = :room_no AND SENDER = :partner_sender AND ISREAD = 'N'";
            $stmt_read = $conn->prepare($update_read_sql);
            $stmt_read->execute([
                ':room_no' => $active_room_no,
                ':partner_sender' => $partner_sender_type
            ]);
        }
    } catch (Exception $e) {
        // 오류 예외 처리
    }
}

// 내 채팅방 목록 가져오기
$chat_list_sql = "SELECT r.ROOMNO, r.ITEMNO, i.TITLE, c.NICKNAME as PARTNER_NICK,
                        (SELECT COUNT(*) 
                         FROM TP202402646.MESSAGE m 
                         WHERE m.ROOMNO = r.ROOMNO 
                           AND m.ISREAD = 'N'
                           AND m.SENDER = CASE WHEN TRIM(r.CNO) = :my_cno_3 THEN 'B' ELSE 'S' END
                        ) AS UNREAD_CNT
                  FROM TP202402646.CHATROOM r
                  INNER JOIN TP202402646.ITEM i ON r.ITEMNO = i.ITEMNO AND TRIM(r.CNO) = TRIM(i.CNO)
                  INNER JOIN TP202402646.CUSTOMER c ON (TRIM(r.CNO) = TRIM(c.CNO) OR TRIM(r.RECEIVECNO) = TRIM(c.CNO))
                  WHERE (TRIM(r.CNO) = :my_cno OR TRIM(r.RECEIVECNO) = :my_cno) AND TRIM(c.CNO) != :my_cno_2";
$stmt_list = $conn->prepare($chat_list_sql);
$stmt_list->execute([
    ':my_cno'   => $my_cno, 
    ':my_cno_2' => $my_cno,
    ':my_cno_3' => $my_cno
]);
$chat_rooms = $stmt_list->fetchAll(PDO::FETCH_ASSOC);

// 받은 구매 요청 리스트 가져오기
$req_list_sql = "SELECT p.REQUESTCNO, p.ITEMNO, p.REQPRICE, p.REQMESSAGE, i.TITLE, c.NICKNAME as BUYER_NICK
                 FROM TP202402646.PURCHASEREQ p
                 INNER JOIN TP202402646.ITEM i ON p.ITEMNO = i.ITEMNO AND TRIM(p.CNO) = TRIM(i.CNO)
                 INNER JOIN TP202402646.CUSTOMER c ON TRIM(p.REQUESTCNO) = TRIM(c.CNO)
                 WHERE TRIM(p.CNO) = :my_cno";
$stmt_req = $conn->prepare($req_list_sql);
$stmt_req->execute([':my_cno' => $my_cno]);
$purchase_requests = $stmt_req->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <title>당근마켓 - 채팅 및 요청함</title>
    <link rel="stylesheet" href="../public/css/style.css">
    <style>
        .chat-wrapper { display: flex; max-width: 1024px; margin: 20px auto; border: 1px solid #e9ecef; height: 600px; background: #fff; border-radius: 12px; overflow: hidden; }
        .chat-sidebar { width: 300px; border-right: 1px solid #e9ecef; display: flex; flex-direction: column; justify-content: space-between; background: #fcfdfe; }
        .sidebar-title { padding: 18px 20px; font-size: 16px; font-weight: bold; color: #212529; border-bottom: 1px solid #e9ecef; }
        .room-list { flex: 1; overflow-y: auto; }
        
        .chat-room-item { padding: 16px 20px; border-bottom: 1px solid #f1f3f5; cursor: pointer; transition: all 0.2s ease-in-out; border-left: 4px solid transparent; }
        .chat-room-item:hover { background-color: #f1f3f5; }
        .chat-room-item.active-chat { background-color: #fff2eb !important; border-left: 5px solid #ff7e36 !important; }

        .chat-box-btn { display: block; background: #ff7e36; color: #fff; text-align: center; padding: 12px; margin: 10px; border-radius: 6px; font-weight: bold; text-decoration: none; font-size: 14px; }
        .chat-main-area { flex: 1; display: flex; flex-direction: column; background: #f8f9fa; }
        .chat-room-header { padding: 15px 20px; background: #fff; border-bottom: 1px solid #e9ecef; display: flex; justify-content: space-between; align-items: center; }
        .chat-message-container { flex: 1; overflow-y: auto; padding: 20px; }
        .chat-input-area { padding: 15px 20px; background: #fff; display: flex; gap: 10px; border-top: 1px solid #e9ecef; }
        .request-list-container { padding: 20px; background: #fff; height: 100%; overflow-y: auto; }
        .request-card { background: #f9f9f9; border: 1px solid #e9e9e9; border-radius: 8px; padding: 16px; margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; }
        .btn-orange { background: #ff7e36; color: #fff; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-weight: bold; text-decoration: none; }
        .unread-badge { background: #ff4d4f; color: #fff; font-size: 11px; font-weight: bold; padding: 2px 7px; border-radius: 10px; min-width: 10px; text-align: center; }
    </style>
    <script>
        function openFinalPriceModal(defaultPrice) {
            document.getElementById('modal_final_price').value = defaultPrice;
            document.getElementById('customPriceModal').style.display = 'flex';
        }

        function closeFinalPriceModal() {
            document.getElementById('customPriceModal').style.display = 'none';
        }

        function submitFinalPriceForm() {
            var priceInput = document.getElementById('modal_final_price').value;
            var numericPrice = parseInt(priceInput.replace(/[^0-9]/g, ''), 10);
            
            if (isNaN(numericPrice) || numericPrice < 0) {
                alert("올바른 금액 숫자를 입력해주세요.");
                return;
            }
            
            if (confirm('최종 거래 금액 ' + numericPrice.toLocaleString() + '원으로 거래를 마감하시겠습니까?')) {
                document.getElementById('hidden_final_price').value = numericPrice;
                document.getElementById('tradeCompleteForm').submit();
            }
        }
    </script>
</head>
<body>
<?php include '../includes/header.php'; ?>

<div class="chat-wrapper">
    <aside class="chat-sidebar">
        <div>
            <div class="sidebar-title">채팅 목록</div>
            <div class="room-list">
                <?php if (empty($chat_rooms)): ?>
                    <div style="text-align:center; color:#868e96; padding: 50px 20px; font-size:14px;">참여 중인 대화방이 없습니다.</div>
                <?php else: ?>
                    <?php foreach ($chat_rooms as $room): ?>
                        <?php 
                            $isActive = ($active_room_no === $room['ROOMNO'] && $view_mode === 'chat') ? 'active-chat' : ''; 
                        ?>
                        <div class="chat-room-item <?php echo $isActive; ?>" onclick="location.href='chat.php?room_no=<?php echo $room['ROOMNO']; ?>&view=chat'">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-weight: bold; font-size:15px; color:#ff7e36;">💬 <?php echo htmlspecialchars($room['PARTNER_NICK']); ?></div>
                                <?php if (intval($room['UNREAD_CNT']) > 0): ?>
                                    <span class="unread-badge"><?php echo $room['UNREAD_CNT']; ?></span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 12px; color: #868e96; margin-top:6px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">📦 <?php echo htmlspecialchars($room['TITLE']); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <div style="border-top: 1px solid #e9ecef; padding: 5px 0; background: #fff;">
            <a href="chat.php?view=request_box" class="chat-box-btn">📩 받은 메시지 요청함 (<?php echo count($purchase_requests); ?>)</a>
        </div>
    </aside>

    <main class="chat-main-area">
        <?php if ($view_mode === 'request_box'): ?>
            <div class="request-list-container">
                <h3 style="margin-top:0; border-bottom:2px solid #333; padding-bottom:10px;">📥 나에게 들어온 구매 및 메시지 요청</h3>
                <?php if (empty($purchase_requests)): ?>
                    <div style="text-align:center; color:#999; padding: 60px 0;"><p>아직 들어온 이웃의 구매 제안 요약이 없습니다.</p></div>
                <?php else: ?>
                    <?php foreach ($purchase_requests as $req): ?>
                        <?php
                        // 🎯 [추가] 해당 구매 요청 건에 대해 이미 개설된 채팅방이 존재하는지 오라클 DB 조회
                        $check_room_sql = "SELECT ROOMNO FROM TP202402646.CHATROOM 
                                           WHERE TRIM(CNO) = :my_cno 
                                             AND TRIM(RECEIVECNO) = :buyer_cno 
                                             AND ITEMNO = :itemno";
                        $stmt_chk_rm = $conn->prepare($check_room_sql);
                        $stmt_chk_rm->execute([
                            ':my_cno'    => $my_cno,
                            ':buyer_cno' => trim($req['REQUESTCNO']),
                            ':itemno'    => $req['ITEMNO']
                        ]);
                        $existing_room = $stmt_chk_rm->fetch(PDO::FETCH_ASSOC);
                        ?>

                        <div class="request-card">
                            <div style="flex: 1; padding-right: 20px;">
                                <h4 style="margin:0 0 6px 0;">매물: <span style="color:#ff7e36;"><?php echo htmlspecialchars($req['TITLE']); ?></span></h4>
                                <p style="margin:4px 0; font-size:14px;">구매 요청자: <b style="color: #ff7e36; font-size: 15px;"><?php echo htmlspecialchars($req['BUYER_NICK']); ?></b> 님</p>
                                <p style="margin:4px 0; font-size:14px;">제안 금액: <span style="color:#ff7e36; font-weight:bold;"><?php echo number_format($req['REQPRICE']); ?>원</span></p>
                                <p style="background:#f0f0f0; padding:10px; border-radius:4px; margin-top:8px; font-size:13px; color:#495057; line-height:1.4;">
                                    💌 요청 메시지:<br><?php echo nl2br(htmlspecialchars($req['REQMESSAGE'])); ?>
                                </p>
                            </div>
                            <div style="text-align: center; min-width: 150px;">
                                <?php if ($existing_room): ?>
                                    <a href="chat.php?room_no=<?php echo $existing_room['ROOMNO']; ?>&view=chat" 
                                       style="display: inline-block; background: #2ecc71; color: white; padding: 10px 18px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; box-shadow: 0 2px 5px rgba(46,204,113,0.2); transition: background 0.15s;">
                                        💬 채팅방으로 이동
                                    </a>
                                <?php else: ?>
                                    <form action="chat.php" method="POST" style="margin:0;">
                                        <input type="hidden" name="action_create_chat" value="1">
                                        <input type="hidden" name="itemno" value="<?php echo $req['ITEMNO']; ?>">
                                        <input type="hidden" name="buyer_cno" value="<?php echo htmlspecialchars(trim($req['REQUESTCNO'])); ?>">
                                        <input type="hidden" name="req_price" value="<?php echo $req['REQPRICE']; ?>">
                                        <input type="hidden" name="req_message" value="<?php echo htmlspecialchars($req['REQMESSAGE']); ?>">
                                        <button type="submit" class="btn-orange">구매요청 수락하기 🤝</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <?php 
            if ($active_room_no > 0 && $view_mode === 'chat') {
                $room_info_sql = "SELECT r.ROOMNO, r.ITEMNO, r.CNO as SELLER_CNO, r.RECEIVECNO as BUYER_CNO, i.TITLE, i.PRICE, i.SELLSTATUS,
                                         c.NICKNAME as PARTNER_NICKNAME
                                  FROM TP202402646.CHATROOM r
                                  INNER JOIN TP202402646.ITEM i ON r.ITEMNO = i.ITEMNO AND TRIM(r.CNO) = TRIM(i.CNO)
                                  INNER JOIN TP202402646.CUSTOMER c ON (TRIM(c.CNO) = CASE WHEN TRIM(r.CNO) = :my_cno_partner THEN TRIM(r.RECEIVECNO) ELSE TRIM(r.CNO) END)
                                  WHERE r.ROOMNO = :room_no";
                $stmt_info = $conn->prepare($room_info_sql);
                $stmt_info->execute([
                    ':my_cno_partner' => $my_cno,
                    ':room_no'        => $active_room_no
                ]);
                $current_room = $stmt_info->fetch(PDO::FETCH_ASSOC);

                if ($current_room) {
                    $my_sender_type = (trim($current_room['SELLER_CNO']) === $my_cno) ? 'S' : 'B';
                    $partner_sender_type = ($my_sender_type === 'S') ? 'B' : 'S';

                    

                    $msg_sql = "SELECT SENDER, CONTENT, ISREAD, TO_CHAR(SENTDATETIME, 'HH24:MI') as ATTIME 
                                FROM TP202402646.MESSAGE WHERE ROOMNO = :room_no ORDER BY SENTDATETIME ASC";
                    $stmt_msg = $conn->prepare($msg_sql);
                    $stmt_msg->execute([':room_no' => $active_room_no]);
                    $messages = $stmt_msg->fetchAll(PDO::FETCH_ASSOC);
                    ?>
                    
                    <div class="chat-room-header" style="padding: 12px 20px;">
                        <div>
                            <div style="font-size: 16px; font-weight: bold; color: #111; margin-bottom: 4px;">
                                👤 <span style="color: #ff7e36; font-size: 17px;"><?php echo htmlspecialchars($current_room['PARTNER_NICKNAME']); ?></span> 님과의 대화
                            </div>
                            <a href="item_detail.php?cno=<?php echo urlencode(trim($current_room['SELLER_CNO'])); ?>&itemno=<?php echo $current_room['ITEMNO']; ?>" style="text-decoration: none; color: inherit;">
                                <span style="font-weight: 500; font-size:13px; color: #666; border-bottom: 1px dashed #bbb;">📦 물품: <?php echo htmlspecialchars($current_room['TITLE']); ?></span>
                            </a>
                            <span style="margin-left:6px; padding:2px 6px; background:#f1f3f5; border-radius:6px; font-size:11px; font-weight:bold; color:#4d5156;"><?php echo htmlspecialchars($current_room['SELLSTATUS']); ?></span>
                        </div>
                        <div>
                            <?php if (trim($current_room['SELLER_CNO']) === $my_cno): ?>
                                <?php if (trim($current_room['SELLSTATUS']) === '판매 중'): ?>
                                    <form action="chat.php" method="POST" style="margin: 0;">
                                        <input type="hidden" name="action_accept_request" value="1">
                                        <input type="hidden" name="item_cno" value="<?php echo htmlspecialchars(trim($current_room['SELLER_CNO'])); ?>">
                                        <input type="hidden" name="itemno" value="<?php echo $current_room['ITEMNO']; ?>">
                                        <input type="hidden" name="room_no" value="<?php echo $active_room_no; ?>">
                                        <button type="submit" class="btn-orange" style="background:#228be6;">지금 예약중 전환</button>
                                    </form>
                                <?php elseif (trim($current_room['SELLSTATUS']) === '예약 중'): ?>
                                    <form id="tradeCompleteForm" action="chat.php" method="POST" style="margin: 0;">
                                        <input type="hidden" name="action_complete_trade" value="1">
                                        <input type="hidden" name="item_cno" value="<?php echo htmlspecialchars(trim($current_room['SELLER_CNO'])); ?>">
                                        <input type="hidden" name="itemno" value="<?php echo $current_room['ITEMNO']; ?>">
                                        <input type="hidden" name="room_no" value="<?php echo $active_room_no; ?>">
                                        <input type="hidden" name="final_price" id="hidden_final_price" value="0">
                                        
                                        <button type="button" class="btn-orange" style="background:#ff7e36; padding: 8px 18px;" onclick="openFinalPriceModal(<?php echo intval($current_room['PRICE']); ?>);">
                                            🤝 거래 완료 완료하기
                                        </button>
                                    </form>

                                    <div id="customPriceModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center;">
                                        <div style="background: #fff; padding: 24px; border-radius: 12px; width: 320px; box-shadow: 0 4px 15px rgba(0,0,0,0.15); text-align: center;">
                                            <h3 style="margin-top: 0; color: #212529; font-size: 16px; font-weight: bold; margin-bottom: 12px;">최종 거래 금액 입력</h3>
                                            <p style="font-size: 13px; color: #666; margin-bottom: 16px; line-height: 1.4;">이웃과 최종 합의된<br>거래 금액을 직접 입력해주세요.</p>
                                            
                                            <div style="position: relative; margin-bottom: 20px;">
                                                <input type="number" id="modal_final_price" style="width: 100%; padding: 10px 35px 10px 12px; border: 1px solid #ccd1d7; border-radius: 6px; font-size: 15px; font-weight: bold; box-sizing: border-box; text-align: right;" placeholder="0">
                                                <span style="position: absolute; right: 12px; top: 11px; font-size: 14px; color: #495057; font-weight: bold;">원</span>
                                            </div>

                                            <div style="display: flex; gap: 8px;">
                                                <button type="button" style="flex: 1; padding: 10px; background: #e9ecef; color: #495057; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 14px;" onclick="closeFinalPriceModal();">취소</button>
                                                <button type="button" style="flex: 1; padding: 10px; background: #ff7e36; color: #fff; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 14px;" onclick="submitFinalPriceForm();">확인</button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="chat-message-container">
                        <?php foreach ($messages as $msg): ?>
                            <?php 
                            $is_me = false;
                            if (trim($current_room['SELLER_CNO']) === $my_cno && $msg['SENDER'] === 'S') $is_me = true;
                            if (trim($current_room['BUYER_CNO']) === $my_cno && $msg['SENDER'] === 'B') $is_me = true;
                            
                            $align = $is_me ? 'right' : 'left';
                            $bg = $is_me ? '#ff7e36; color:#fff;' : '#fff; border:1px solid #e2e5e8; color:#212529;';
                            ?>
                            <div style="text-align: <?php echo $align; ?>; margin-bottom: 15px;">
                                <?php if ($is_me && $msg['ISREAD'] === 'N'): ?>
                                    <span style="font-size: 11px; color: #ff7e36; font-weight: bold; margin-right: 5px; display: inline-block; vertical-align: bottom;">1</span>
                                <?php endif; ?>

                                <div style="display: inline-block; padding: 11px 16px; border-radius: 12px; background: <?php echo $bg; ?>; max-width: 65%; text-align: left; font-size:14px; line-height:1.5; word-break: break-all;">
                                    <?php echo nl2br(htmlspecialchars($msg['CONTENT'])); ?>
                                </div>
                                <div style="font-size: 10px; color:#adb5bd; margin-top: 3px;"><?php echo $msg['ATTIME']; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <form action="chat.php?room_no=<?php echo $active_room_no; ?>&view=chat" method="POST" class="chat-input-area">
                        <input type="hidden" name="room_no" value="<?php echo $active_room_no; ?>">
                        <input type="text" name="content" placeholder="신뢰할 수 있는 거래 대화를 나누어보세요." style="flex:1; padding:12px; border:1px solid #ccd1d7; border-radius:6px; font-size:14px;" required autocomplete="off">
                        <button type="submit" name="send_message" class="btn-orange">전송</button>
                    </form>
                <?php }
            } else { ?>
                <div style="flex:1; display:flex; justify-content:center; align-items:center; color:#adb5bd; font-size:15px;">
                    대화방을 선택하거나 메시지 요청함을 확인해 보세요.
                </div>
            <?php } ?>
        <?php endif; ?>
    </main>
</div>

<?php include '../includes/footer.php'; ?>
</body>
</html>