<?php

session_start();
require_once '../config/db.php';

$error_msg = "";
$show_register_link = false;

// POST 요청(로그인 버튼 클릭) 처리
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $cno = isset($_POST['cno']) ? trim($_POST['cno']) : '';
    $passwd = isset($_POST['passwd']) ? trim($_POST['passwd']) : '';

    if (!empty($cno) && !empty($passwd)) {
        try {
            // 회원 존재 여부 및 패스워드 검증
            $sql = "SELECT CNO, PASSWD, NICKNAME FROM CUSTOMER WHERE CNO = :cno";
            $stmt = $conn->prepare($sql);
            $stmt->bindParam(':cno', $cno);
            $stmt->execute();
            
            $user = $stmt->fetch();

            if ($user) {
                // 패스워드 대조
                if ($passwd === $user['PASSWD']) {
                    // 공통 세션 저장
                    $_SESSION['user_cno'] = $user['CNO'];
                    $_SESSION['user_nickname'] = $user['NICKNAME'];
                    
                    // 회원번호가 'C0'인 경우 관리자 권한 부여
                    if ($user['CNO'] === 'C0') {
                        $_SESSION['is_admin'] = true;
                        
                        header("Location: index.php"); 
                    } else {
                        $_SESSION['is_admin'] = false;
                        header("Location: index.php");
                    }
                    exit;
                } else {
                    $error_msg = "비밀번호가 일치하지 않습니다.";
                }
            } else {
                // 회원 정보가 존재하지 않는 상황 처리 요구사항 반영
                $error_msg = "존재하지 않는 회원 정보입니다. 회원가입을 하시겠습니까?";
                $show_register_link = true;
            }
        } catch (PDOException $e) {
            $error_msg = "로그인 처리 중 오류가 발생했습니다: " . $e->getMessage();
        }
    } else {
        $error_msg = "회원번호와 비밀번호를 모두 입력해주세요.";
    }
}


include_once '../includes/header.php';
?>

<div class="auth-box">
    <h2>로그인</h2>
    
    <?php if (!empty($error_msg)): ?>
        <div class="error-box">
            <p><?php echo htmlspecialchars($error_msg); ?></p>
            <?php if ($show_register_link): ?>
                <a href="register.php">회원가입 하러가기</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form action="login.php" method="POST">
        <div class="form-group">
            <label for="cno">회원번호(ID)</label>
            <input type="text" name="cno" id="cno" class="form-control" placeholder="회원번호를 입력하세요." value="<?php echo isset($cno) ? htmlspecialchars($cno) : ''; ?>">
        </div>
        
        <div class="form-group">
            <label for="passwd">비밀번호</label>
            <input type="password" name="passwd" id="passwd" class="form-control" placeholder="비밀번호를 입력하세요.">
        </div>
        
        <button type="submit" class="btn-submit">로그인</button>
    </form>

    <div class="auth-footer-link">
        아직 회원이 아니신가요? <a href="register.php">회원가입</a>
    </div>
</div>

<?php

include_once '../includes/footer.php';
?>