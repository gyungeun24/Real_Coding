<?php

session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인 후 구매 요청이 가능합니다.'); window.location.href='login.php';</script>";
    exit;
}

$my_cno = trim($_SESSION['user_cno']);
$item_cno = isset($_GET['cno']) ? trim($_GET['cno']) : '';
$itemno = isset($_GET['itemno']) ? intval($_GET['itemno']) : 0;

// 본인 등록 상품에 대한 요청 방지
if ($item_cno === $my_cno) {
    echo "<script>alert('본인이 등록한 물품에는 구매 요청을 보낼 수 없습니다.'); window.history.back();</script>";
    exit;
}

try {
    // 상품 정보 조회 및 현재 판매 상태 정합성 체크
    $item_sql = "SELECT i.TITLE, i.PRICE, i.SELLSTATUS, c.NICKNAME 
                 FROM TP202402646.ITEM i
                 INNER JOIN TP202402646.CUSTOMER c ON i.CNO = c.CNO
                 WHERE TRIM(i.CNO) = :cno AND i.ITEMNO = :itemno";
    $stmt = $conn->prepare($item_sql);
    $stmt->execute([':cno' => $item_cno, ':itemno' => $itemno]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    
    if (!$item) {
        echo "<script>alert('존재하지 않는 상품이거나 판매자 정보가 올바르지 않습니다.'); window.history.back();</script>";
        exit;
    }

    //  이미 예약 중이거나 완료된 매물은 새 구매요청 원천 차단
    if (trim($item['SELLSTATUS']) === '예약 중') {
        echo "<script>alert('현재 다른 이웃과 거래가 진행 중인 상품이므로 새로운 구매 요청이 불가합니다.'); window.history.back();</script>";
        exit;
    } elseif (trim($item['SELLSTATUS']) === '거래 완료' || trim($item['SELLSTATUS']) === '판매 완료') {
        echo "<script>alert('이미 거래 완료된 상품입니다.'); window.history.back();</script>";
        exit;
    }
} catch (PDOException $e) {
    die("데이터 조회 오류: " . $e->getMessage());
}

// 구매 요청 처리 (POST 요청)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $req_price = intval($_POST['req_price']);
    $req_message = trim($_POST['req_message']);

    try {
        
        $conn->beginTransaction();

        // 중복 요청 방지 및 이미지 스펙(REQUESTCNO, CNO, ITEMNO, REQPRICE, REQMESSAGE, REQDATETIME)에 맞춘 INSERT 실행
        $insert_sql = "INSERT INTO TP202402646.PURCHASEREQ (REQUESTCNO, CNO, ITEMNO, REQPRICE, REQMESSAGE, REQDATETIME)
                       VALUES (:my_cno, :item_cno, :itemno, :price, :msg, SYSDATE)";
        
        $ins_stmt = $conn->prepare($insert_sql);
        $ins_stmt->execute([
            ':my_cno'   => $my_cno,
            ':item_cno' => $item_cno,
            ':itemno'   => $itemno,
            ':price'    => $req_price,
            ':msg'      => $req_message
        ]);

        // 오라클 데이터베이스에 데이터를 완전히 영구 반영(확정 수록)하기 위해 커밋
        $conn->commit();

        // 🎯 [수정] 리다이렉트 경로를 마이페이지의 구매 요청 탭 파라미터(?tab=purchase)로 변경
        echo "<script>alert('이웃에게 안전하게 구매 제안 및 대화 요청을 전달했습니다.');window.location.href='mypage.php?tab=purchase';</script>";
        exit;
        
    } catch (PDOException $e) {
        // 에러 발생 시 진행 중이던 트랜잭션 안전하게 롤백
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        
        // 이미 보낸 이력이 있거나(PK 위반) DB 에러 발생 시 디버깅을 위한 에러 경고 메시지 출력
        echo "<script>alert('이미 해당 상품에 대해 제안을 발송하셨거나 오류가 발생했습니다. (내역: " . addslashes($e->getMessage()) . ")'); window.location.href='index.php';</script>";
        exit;
    }
}

include_once '../includes/header.php';
$recommended_message = "안녕하세요! 올려두신 중고 매물 글 보고 연락드렸습니다. 혹시 제안드린 금액으로 따뜻한 직거래 가능할까요?";
?>

<div class="container" style="max-width: 650px; margin: 40px auto; padding: 25px; background: #fff; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.15);">
    <h3 style="margin-top:0; border-bottom: 2px solid #ff7e36; padding-bottom: 12px; color: #333;">🤝 구매 및 첫 대화 제안하기</h3>
    
    <div style="background: #fff8f5; border: 1px solid #ffe8df; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
        <p style="margin: 3px 0; font-size:14px; color:#555;">📢 <b>판매자 이웃:</b> <?php echo htmlspecialchars(trim($item['NICKNAME'])); ?> 님</p>
        <p style="margin: 3px 0; font-size:14px; color:#555;">📦 <b>대상 상품:</b> <?php echo htmlspecialchars($item['TITLE']); ?></p>
        <p style="margin: 3px 0; font-size:14px; color:#555;">💰 <b>원래 판매가:</b> <span style="font-weight:bold; color:#ff7e36;"><?php echo number_format($item['PRICE']); ?>원</span></p>
    </div>

    <form action="purchase_req_form.php?cno=<?php echo urlencode($item_cno); ?>&itemno=<?php echo $itemno; ?>" method="POST">
        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:6px; font-weight:bold;">제안할 희망 가격 (원)</label>
            <input type="number" name="req_price" value="<?php echo htmlspecialchars($item['PRICE']); ?>" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px; font-weight:bold; color:#ff7e36;">
        </div>

        <div class="form-group" style="margin-bottom: 20px;">
            <label style="display:block; margin-bottom:6px; font-weight:bold;">첫 대화 메시지 양식</label>
            <textarea name="req_message" rows="5" required style="width:100%; padding:12px; border:1px solid #ddd; border-radius:4px; font-size:13px; line-height:1.5; color:#333; resize:none;"><?php echo htmlspecialchars($recommended_message); ?></textarea>
        </div>

        <div style="display:flex; gap:10px;">
            <a href="item_detail.php?cno=<?php echo urlencode($item_cno); ?>&itemno=<?php echo $itemno; ?>" 
               style="flex:1; text-align:center; background:#eee; color:#333; padding:12px; border-radius:4px; text-decoration:none; font-weight:bold; font-size:14px; white-space: nowrap;">
               돌아가기
            </a>
            <button type="submit" 
                    style="flex:2; background:#ff7e36; color:#fff; padding:12px; border:none; border-radius:4px; font-weight:bold; font-size:14px; cursor:pointer; white-space: nowrap;">
                    제안 및 메시지 전송
            </button>
        </div>
    </form>
</div>

<?php include_once '../includes/footer.php'; ?>