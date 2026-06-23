<?php

session_start();
require_once '../config/db.php';

// 로그인 체크
if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인 후 이용 가능한 서비스입니다.'); window.location.href='login.php';</script>";
    exit;
}

$my_cno = trim($_SESSION['user_cno']);
$error_msg = "";

// 회원 정보 수정 처리 로직 (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $new_nickname = trim($_POST['nickname']);
    $new_region = trim($_POST['region']);
    $new_passwd = trim($_POST['passwd']);

    if (!empty($new_nickname) && !empty($new_region)) {
        try {
            $conn->beginTransaction();

            // 닉네임 중복 체크 (나를 제외한 다른 사람 중 중복이 있는지 확인)
            $nick_chk = $conn->prepare("SELECT COUNT(*) FROM TP202402646.CUSTOMER WHERE NICKNAME = :nickname AND TRIM(CNO) != :my_cno");
            $nick_chk->execute([':nickname' => $new_nickname, ':my_cno' => $my_cno]);
            
            if ($nick_chk->fetchColumn() > 0) {
                $error_msg = "이미 사용 중인 닉네임입니다.";
                $conn->rollBack();
            } else {
                // 비밀번호 변경 여부에 따른 동적 쿼리 실행
                if (!empty($new_passwd)) {
                    // 비밀번호 입력 시 같이 변경
                    $up_sql = "UPDATE TP202402646.CUSTOMER SET NICKNAME = :nickname, REGION = :region, PASSWD = :passwd WHERE TRIM(CNO) = :my_cno";
                    $up_stmt = $conn->prepare($up_sql);
                    $up_stmt->execute([':nickname' => $new_nickname, ':region' => $new_region, ':passwd' => $new_passwd, ':my_cno' => $my_cno]);
                } else {
                    // 비밀번호 공란 시 기존 비밀번호 유지
                    $up_sql = "UPDATE TP202402646.CUSTOMER SET NICKNAME = :nickname, REGION = :region WHERE TRIM(CNO) = :my_cno";
                    $up_stmt = $conn->prepare($up_sql);
                    $up_stmt->execute([':nickname' => $new_nickname, ':region' => $new_region, ':my_cno' => $my_cno]);
                }

                $conn->commit();
                
                // 세션의 닉네임 정보도 실시간 업데이트
                $_SESSION['user_nickname'] = $new_nickname;
                
                echo "<script>alert('회원 정보가 성공적으로 수정되었습니다!'); location.href='mypage.php';</script>";
                exit;
            }
        } catch (PDOException $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            $error_msg = "수정 중 데이터베이스 오류: " . $e->getMessage();
        }
    } else {
        $error_msg = "닉네임과 거주지역은 필수 입력 항목입니다.";
    }
}

$profile = null;
$my_items = [];
$my_purchase_requests = [];

try {
    // 내 회원 정보 조회
    $user_sql = "SELECT NICKNAME, PHONE, REGION, PASSWD FROM TP202402646.CUSTOMER WHERE CNO = :cno";
    $user_stmt = $conn->prepare($user_sql);
    $user_stmt->execute([':cno' => $my_cno]);
    $profile = $user_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$profile) {
        session_destroy();
        echo "<script>alert('존재하지 않는 회원 정보입니다. 다시 로그인 해주세요.'); window.location.href='login.php';</script>";
        exit;
    }

    // 내가 등록한 판매글 목록 조회
    $item_sql = "SELECT ITEMNO, TITLE, PRICE, SELLSTATUS, 
                        TO_CHAR(REGDATETIME, 'YYYY-MM-DD HH24:MI') AS REGDATE_TEXT
                 FROM TP202402646.ITEM 
                 WHERE CNO = :cno
                 ORDER BY REGDATETIME DESC";
    $item_stmt = $conn->prepare($item_sql);
    $item_stmt->execute([':cno' => $my_cno]);
    $my_items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 내가 '구매 요청'을 보낸 물건 목록 조회
    $req_sql = "SELECT p.REQUESTCNO, p.CNO AS SELLER_CNO, p.ITEMNO, p.REQPRICE, p.REQMESSAGE,
                       TO_CHAR(p.REQDATETIME, 'YYYY-MM-DD HH24:MI') AS REQ_DATE,
                       i.TITLE AS ITEM_TITLE
                FROM TP202402646.PURCHASEREQ p
                INNER JOIN TP202402646.ITEM i ON p.CNO = i.CNO AND p.ITEMNO = i.ITEMNO
                WHERE TRIM(p.REQUESTCNO) = :my_cno
                ORDER BY p.REQDATETIME DESC";
                
    $req_stmt = $conn->prepare($req_sql);
    $req_stmt->execute([':my_cno' => $my_cno]);
    $my_purchase_requests = $req_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("마이페이지 데이터를 가져오는 중 오류 발생: " . $e->getMessage());
}

include_once '../includes/header.php';
?>

<style>
    .edit-btn-zone { text-align: right; margin-top: 10px; }
    .btn-edit-toggle { background: #ff7e36; color: #fff; border: none; padding: 8px 16px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 13px; }
    .profile-edit-box { display: none; background: #fff; border: 1px solid #ff7e36; border-radius: 8px; padding: 20px; margin-bottom: 30px; box-shadow: 0 4px 10px rgba(255,126,54,0.08); }
    
    .region-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); justify-content: center; align-items: center; }
    .modal-content { background: #fff; padding: 25px; border-radius: 12px; width: 90%; max-width: 400px; box-shadow: 0 4px 15px rgba(0,0,0,0.15); text-align: center; }
    .modal-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 20px 0; }
    .modal-tag-btn { background: #f1f3f5; border: 1px solid #dee2e6; padding: 10px 5px; font-size: 13px; font-weight: 500; border-radius: 6px; cursor: pointer; transition: 0.15s; color:#333; }
    .modal-tag-btn:hover { background: #ff7e36; color: #fff; border-color: #ff7e36; }
    .close-modal-btn { background: #6c757d; color: #fff; border: none; padding: 10px; width: 100%; border-radius: 6px; font-weight: bold; cursor: pointer; }
</style>

<div class="mypage-wrapper" style="max-width: 1024px; margin: 0 auto; padding: 40px 20px;">
    
    <?php if(!empty($error_msg)): ?>
        <div class="error-box" style="margin-bottom: 20px; background:#fff5f5; color:#c92a2a; padding:12px; border-radius:6px; border:1px solid #ffc9c9; font-size:14px;"><?php echo $error_msg; ?></div>
    <?php endif; ?>

    <section class="profile-section">
        <div class="profile-avatar">🥕</div>
        <div class="profile-details" style="position: relative; width:100%;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h2 class="profile-nickname" style="margin:0;"><?php echo htmlspecialchars($profile['NICKNAME']); ?></h2>
                <button onclick="toggleEditForm()" class="btn-edit-toggle">⚙️ 내 정보 수정</button>
            </div>
            <div class="profile-meta" style="margin-top: 10px;">
                <span class="meta-item">📍 거주지역: <b id="current-region-display" style="color:#222;"><?php echo htmlspecialchars($profile['REGION'] ? $profile['REGION'] : '미지정'); ?></b></span>
                <span class="meta-divider">|</span>
                <span class="meta-item">📱 연락처: <?php echo htmlspecialchars($profile['PHONE'] ? $profile['PHONE'] : '미등록'); ?></span>
                <span class="meta-divider">|</span>
                <span class="meta-item">🆔 회원번호: <?php echo htmlspecialchars($my_cno); ?></span>
            </div>
        </div>
    </section>

    <section id="editProfileBox" class="profile-edit-box">
        <h3 style="margin-top:0; color:#ff7e36; border-bottom:1px solid #eee; padding-bottom:8px; margin-bottom:15px;">🔒 내 정보 수정하기</h3>
        <form action="mypage.php" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
            <input type="hidden" name="update_profile" value="1">

            <div style="display:flex; flex-direction:column; gap:4px;">
                <label style="font-size:13px; font-weight:bold; color:#4d5156;">닉네임 변경</label>
                <input type="text" name="nickname" value="<?php echo htmlspecialchars($profile['NICKNAME']); ?>" required style="padding:10px; border:1px solid #ccd1d7; border-radius:6px;">
            </div>

            <div style="display:flex; flex-direction:column; gap:4px;">
                <label style="font-size:13px; font-weight:bold; color:#4d5156;">거주지역 선택</label>
                <div style="display:flex; gap:8px;">
                    <input type="text" id="regionInput" name="region" value="<?php echo htmlspecialchars($profile['REGION']); ?>" readonly required style="padding:10px; border:1px solid #ccd1d7; border-radius:6px; flex:1; background:#f8f9fa; cursor:pointer;" onclick="openRegionModal()">
                    <button type="button" onclick="openRegionModal()" style="background:#495057; color:#fff; border:none; padding:0 15px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:13px;">지역 검색 🔍</button>
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:4px;">
                <label style="font-size:13px; font-weight:bold; color:#4d5156;">비밀번호 변경 <span style="font-weight:normal; color:#aaa; font-size:11px;">(변경 시에만 입력)</span></label>
                <input type="password" name="passwd" placeholder="새로운 비밀번호를 입력해 주세요." style="padding:10px; border:1px solid #ccd1d7; border-radius:6px;">
            </div>

            <div style="display:flex; gap:10px; margin-top:10px;">
                <button type="submit" style="flex:2; background:#ff7e36; color:#fff; border:none; padding:12px; border-radius:6px; font-weight:bold; cursor:pointer;">저장 완료</button>
                <button type="button" onclick="toggleEditForm()" style="flex:1; background:#fff; color:#495057; border:1px solid #ccd1d7; padding:12px; border-radius:6px; font-weight:bold; cursor:pointer;">닫기</button>
            </div>
        </form>
    </section>

    <section class="tabs-section">
        <div class="tabs-header">
            <button class="tab-btn active" onclick="switchTab(event, 'salesTab')" style="width: 50%;">내가 쓴 판매글 (<?php echo count($my_items); ?>)</button>
            <button id="purchase-tab-btn" class="tab-btn" onclick="switchTab(event, 'purchaseTab')" style="width: 50%;">내 구매 요청 내역 (<?php echo count($my_purchase_requests); ?>)</button>
        </div>

        <div class="tabs-content-wrapper">
            
            <div id="salesTab" class="tab-panel active">
                <?php if (empty($my_items)): ?>
                    <div class="empty-list-box">등록한 판매 중고 상품이 없습니다.</div>
                <?php else: ?>
                    <div class="mypage-list">
                        <?php foreach ($my_items as $item): ?>
                            <div class="mypage-list-item">
                                <div class="list-item-main">
                                    <a href="item_detail.php?cno=<?php echo urlencode($my_cno); ?>&itemno=<?php echo urlencode($item['ITEMNO']); ?>" class="item-title-link">
                                        <h4><?php echo htmlspecialchars($item['TITLE']); ?></h4>
                                    </a>
                                    <div class="item-price-text"><?php echo number_format($item['PRICE']); ?>원</div>
                                    <div class="item-date-text">등록일: <?php echo htmlspecialchars($item['REGDATE_TEXT']); ?></div>
                                </div>
                                <div class="list-item-side">
                                    <?php
                                        $status = $item['SELLSTATUS'];
                                        $badge_class = 'badge-sale';
                                        if ($status === '예약 중') $badge_class = 'badge-reserve';
                                        if ($status === '거래 완료' || $status === '판매 완료') $badge_class = 'badge-done';
                                    ?>
                                    <span class="status-badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($status); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div id="purchaseTab" class="tab-panel">
                <?php if (empty($my_purchase_requests)): ?>
                    <div class="empty-list-box">보낸 구매 요청 내역이 없습니다.</div>
                <?php else: ?>
                    <div class="mypage-list">
                        <?php foreach ($my_purchase_requests as $req): ?>
                            <div class="mypage-list-item request-item-card">
                                <div class="list-item-main" style="width: 100%;">
                                    <span class="target-item-tag">대상 상품</span>
                                    <a href="item_detail.php?cno=<?php echo urlencode($req['SELLER_CNO']); ?>&itemno=<?php echo urlencode($req['ITEMNO']); ?>" class="item-title-link">
                                        <h4><?php echo htmlspecialchars($req['ITEM_TITLE']); ?></h4>
                                    </a>
                                    <div class="proposal-price">제안 가격: <b><?php echo number_format($req['REQPRICE']); ?>원</b></div>
                                    <div class="proposal-message">✉️ 전송 메시지: "<?php echo htmlspecialchars($req['REQMESSAGE']); ?>"</div>
                                    <div class="item-date-text">요청 시각: <?php echo htmlspecialchars($req['REQ_DATE']); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<div id="regionModal" class="region-modal">
    <div class="modal-content">
        <h3 style="margin:0; border-bottom:1px solid #eee; padding-bottom:10px;">📍 거주지역 선택</h3>
        <p style="font-size:12px; color:#888; margin-top:5px;">원하시는 거주 지역을 클릭해 주세요.</p>
        
        <div class="modal-grid">
            <button type="button" class="modal-tag-btn" onclick="selectRegion('전국')">전국</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('서울')">서울</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('경기')">경기</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('인천')">인천</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('강원')">강원</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('대전')">대전</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('세종')">세종</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('충남')">충남</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('충북')">충북</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('부산')">부산</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('울산')">울산</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('경남')">경남</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('경북')">경북</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('대구')">대구</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('광주')">광주</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('전남')">전남</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('전북')">전북</button>
            <button type="button" class="modal-tag-btn" onclick="selectRegion('제주')">제주</button>
        </div>
        
        <button type="button" class="close-modal-btn" onclick="closeRegionModal()">닫기</button>
    </div>
</div>

<script>
// 정보수정박스 토글 함수
function toggleEditForm() {
    const box = document.getElementById('editProfileBox');
    if(box.style.display === 'block') {
        box.style.display = 'none';
    } else {
        box.style.display = 'block';
    }
}

// 모달 제어 함수 스크립트 단락
function openRegionModal() {
    document.getElementById('regionModal').style.display = 'flex';
}

function closeRegionModal() {
    document.getElementById('regionModal').style.display = 'none';
}

// 지역 선택 처리 및 인풋 바인딩
function selectRegion(regionName) {
    document.getElementById('regionInput').value = regionName;
    closeRegionModal();
}

// 탭 스위칭 기능
function switchTab(event, tabId) {
    const tabPanels = document.getElementsByClassName('tab-panel');
    for (let i = 0; i < tabPanels.length; i++) {
        tabPanels[i].classList.remove('active');
    }

    const tabButtons = document.getElementsByClassName('tab-btn');
    for (let i = 0; i < tabButtons.length; i++) {
        tabButtons[i].classList.remove('active');
    }

    document.getElementById(tabId).classList.add('active');
    event.currentTarget.classList.add('active');
}

// 🎯 [추가] URL 파라미터 체크 후 자동으로 '구매 요청 내역' 탭을 클릭해주는 스크립트
document.addEventListener("DOMContentLoaded", function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'purchase') {
        const purchaseBtn = document.getElementById('purchase-tab-btn');
        if (purchaseBtn) {
            purchaseBtn.click(); // 버튼 클릭 시뮬레이션으로 관련 클래스 자동 변경 처리됨
        }
    }
});
</script>

<?php
include_once '../includes/footer.php';
?>