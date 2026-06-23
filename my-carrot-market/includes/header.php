<?php

// 세션이 시작되지 않은 경우에만 세션 시작
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>당근마켓 스타일 중고거래</title>
    <link rel="stylesheet" href="../public/css/style.css">
</head>
<body>

<header class="main-header">
    <div class="header-container">
        <div class="logo-area">
            <a href="index.php" class="logo-text">당근마켓</a>
        </div>
        
        <nav class="nav-menu">
            <?php if (isset($_SESSION['user_cno'])): ?>
                <?php if (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] === true): ?>
                    <span class="user-welcome" style="color: #d941c5;"><b>[관리자] <?php echo htmlspecialchars($_SESSION['user_nickname']); ?></b>님 로그인 중</span>
                    <a href="admin_dashboard.php" class="nav-btn" style="color: #d941c5; font-weight: bold;">관리자 페이지</a>
                <?php else: ?>
                    <span class="user-welcome"><b><?php echo htmlspecialchars($_SESSION['user_nickname']); ?></b>님 환영합니다!</span>
                <?php endif; ?>
                
                <a href="logout.php" class="nav-btn">로그아웃</a>
            <?php else: ?>
                <a href="login.php" class="nav-btn">로그인</a>
                <a href="register.php" class="nav-btn register-btn">회원가입</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="main-content">