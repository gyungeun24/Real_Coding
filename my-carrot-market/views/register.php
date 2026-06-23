<?php

session_start();
require_once '../config/db.php';

$error_msg = "";

// POST 요청(회원가입 제출) 처리
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $cno = isset($_POST['cno']) ? trim($_POST['cno']) : '';
    $passwd = isset($_POST['passwd']) ? trim($_POST['passwd']) : '';
    $nickname = isset($_POST['nickname']) ? trim($_POST['nickname']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $region = isset($_POST['region']) ? trim($_POST['region']) : '';

    if (!empty($cno) && !empty($passwd) && !empty($nickname) && !empty($region)) {
        try {
            // 회원번호(CNO) 및 닉네임(NICKNAME) 중복 검사
            $check_sql = "SELECT CNO, NICKNAME FROM CUSTOMER WHERE CNO = :cno OR NICKNAME = :nickname";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bindParam(':cno', $cno);
            $check_stmt->bindParam(':nickname', $nickname);
            $check_stmt->execute();
            
            $existing_user = $check_stmt->fetch();

            if ($existing_user) {
                if ($existing_user['CNO'] === $cno) {
                    $error_msg = "이미 존재하는 회원번호입니다.";
                } else if ($existing_user['NICKNAME'] === $nickname) {
                    $error_msg = "이미 사용 중인 닉네임입니다.";
                }
            } else {
                // 중복이 없을 시 신규 회원 등록 데이터 삽입
                $insert_sql = "INSERT INTO CUSTOMER (CNO, PASSWD, NICKNAME, PHONE, REGION) 
                               VALUES (:cno, :passwd, :nickname, :phone, :region)";
                
                $insert_stmt = $conn->prepare($insert_sql);
                
                $insert_stmt->bindParam(':cno', $cno);
                $insert_stmt->bindParam(':passwd', $passwd); 
                $insert_stmt->bindParam(':nickname', $nickname);
                $insert_stmt->bindParam(':phone', $phone);
                $insert_stmt->bindParam(':region', $region);
                
                $insert_stmt->execute();

                // 성공 시 스크립트 알림 후 로그인 이동
                echo "<script>
                        alert('회원가입이 완료되었습니다!');
                        window.location.href = 'login.php';
                      </script>";
                exit;
            }
        } catch (PDOException $e) {
            $error_msg = "회원가입 처리 중 오류가 발생했습니다: " . $e->getMessage();
        }
    } else {
        $error_msg = "모든 필수 입력 값을 채워주세요.";
    }
}


include_once '../includes/header.php';
?>

<style>

    .region-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); justify-content: center; align-items: center; }
    .modal-content { background: #fff; padding: 25px; border-radius: 12px; width: 90%; max-width: 400px; box-shadow: 0 4px 15px rgba(0,0,0,0.15); text-align: center; }
    .modal-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 20px 0; }
    .modal-tag-btn { background: #f1f3f5; border: 1px solid #dee2e6; padding: 10px 5px; font-size: 13px; font-weight: 500; border-radius: 6px; cursor: pointer; transition: 0.15s; color:#333; }
    .modal-tag-btn:hover { background: #ff7e36; color: #fff; border-color: #ff7e36; }
    .close-modal-btn { background: #6c757d; color: #fff; border: none; padding: 10px; width: 100%; border-radius: 6px; font-weight: bold; cursor: pointer; }
</style>

<div class="auth-box">
    <h2>회원가입</h2>

    <?php if (!empty($error_msg)): ?>
        <div class="error-box">
            <p><?php echo htmlspecialchars($error_msg); ?></p>
        </div>
    <?php endif; ?>

    <form id="registerForm" action="register.php" method="POST">
        <div class="form-group">
            <label for="cno">회원번호</label>
            <input type="text" name="cno" id="cno" class="form-control" placeholder="사용할 회원번호를 입력하세요." value="<?php echo isset($cno) ? htmlspecialchars($cno) : ''; ?>">
        </div>

        <div class="form-group">
            <label for="passwd">비밀번호</label>
            <input type="password" name="passwd" id="passwd" class="form-control" placeholder="비밀번호를 입력하세요.">
        </div>

        <div class="form-group">
            <label for="nickname">닉네임</label>
            <input type="text" name="nickname" id="nickname" class="form-control" placeholder="서비스 내에서 사용할 닉네임" value="<?php echo isset($nickname) ? htmlspecialchars($nickname) : ''; ?>">
        </div>

        <div class="form-group">
            <label for="phone">전화번호</label>
            <input type="text" name="phone" id="phone" class="form-control" placeholder="예: 010-1234-5678" value="<?php echo isset($phone) ? htmlspecialchars($phone) : ''; ?>">
        </div>

        <div class="form-group">
            <label for="regionInput">거주지역</label>
            <div style="display:flex; gap:8px;">
                <input type="text" id="regionInput" name="region" class="form-control" placeholder="지역 선택 버튼을 눌러주세요." readonly required style="background:#f8f9fa; cursor:pointer;" onclick="openRegionModal()" value="<?php echo isset($region) ? htmlspecialchars($region) : ''; ?>">
                <button type="button" onclick="openRegionModal()" style="background:#495057; color:#fff; border:none; padding:0 15px; border-radius:6px; font-weight:bold; cursor:pointer; font-size:13px; white-space:nowrap;">지역 선택 🔍</button>
            </div>
        </div>

        <button type="submit" class="btn-submit">동네 가입하기</button>
    </form>

    <div class="auth-footer-link">
        이미 계정이 있으신가요? <a href="login.php">로그인하기</a>
    </div>
</div>

<div id="regionModal" class="region-modal">
    <div class="modal-content">
        <h3 style="margin:0; border-bottom:1px solid #eee; padding-bottom:10px;">📍 거주지역 선택</h3>
        <p style="font-size:12px; color:#888; margin-top:5px;">본인의 주 거주 지역을 클릭해 주세요.</p>
        
        <div class="modal-grid">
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
// 모달 열기/닫기 및 데이터 선택 바인딩 함수 스크립트
function openRegionModal() {
    document.getElementById('regionModal').style.display = 'flex';
}

function closeRegionModal() {
    document.getElementById('regionModal').style.display = 'none';
}

function selectRegion(regionName) {
    document.getElementById('regionInput').value = regionName;
    closeRegionModal();
}
</script>

<script src="../public/js/register.js"></script>

<?php

include_once '../includes/footer.php';
?>