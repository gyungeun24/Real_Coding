

document.addEventListener("DOMContentLoaded", function() {
    const registerForm = document.getElementById("registerForm");

    if (registerForm) {
        registerForm.addEventListener("submit", function(event) {
            // 입력 요소 가져오기
            const cno = document.getElementById("cno").value.trim();
            const passwd = document.getElementById("passwd").value.trim();
            const nickname = document.getElementById("nickname").value.trim();
            const phone = document.getElementById("phone").value.trim();
            const region = document.getElementById("region").value.trim();

            // 유효성 검사 플래그
            let valid = true;
            let errorMessage = "";

            // 필수값 빈칸 체크
            if (!cno) {
                errorMessage = "회원번호를 입력해주세요.";
                valid = false;
            } else if (!passwd) {
                errorMessage = "비밀번호를 입력해주세요.";
                valid = false;
            } else if (!nickname) {
                errorMessage = "닉네임을 입력해주세요.";
                valid = false;
            } else if (!phone) {
                errorMessage = "전화번호를 입력해주세요.";
                valid = false;
            } else if (!region) {
                errorMessage = "거주지역을 입력해주세요.";
                valid = false;
            }

            // 오류가 있을 경우 폼 제출 중단 및 경고 띄우기
            if (!valid) {
                event.preventDefault(); // 폼 전송 막기
                alert(errorMessage);
            }
        });
    }
});