<?php

session_start();

// 1. 모든 세션 변수 변수 초기화
$_SESSION = array();

// 2. 세션 쿠키가 사용 중인 경우 쿠키도 완전히 삭제
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. 서버 측 세션 파일 및 데이터 파괴
session_destroy();

// 4. 안전하게 로그인 페이지(login.php)로 리다이렉트
header("Location: login.php");
exit;
?>