// public/js/item_register.js
document.addEventListener("DOMContentLoaded", function () {
    const registerForm = document.getElementById("registerForm");

    if (registerForm) {
        registerForm.addEventListener("submit", function (e) {
            const title = document.getElementById("title").value.trim();
            const category = document.getElementById("category").value;
            const price = document.getElementById("price").value.trim();
            const description = document.getElementById("description").value.trim();

            // 1. 제목 유효성 검사
            if (title === "") {
                alert("글 제목을 입력해 주세요.");
                document.getElementById("title").focus();
                e.preventDefault();
                return false;
            }

            // 2. 카테고리 유효성 검사
            if (category === "") {
                alert("카테고리를 선택해 주세요.");
                document.getElementById("category").focus();
                e.preventDefault();
                return false;
            }

            // 3. 가격 유효성 검사
            if (price === "") {
                alert("가격을 입력해 주세요. (무료 나눔은 0 입력)");
                document.getElementById("price").focus();
                e.preventDefault();
                return false;
            }

            if (isNaN(price) || parseInt(price) < 0) {
                alert("가격은 0 이상의 올바른 숫자만 입력 가능합니다.");
                document.getElementById("price").focus();
                e.preventDefault();
                return false;
            }

            // 4. 상세 설명 유효성 검사
            if (description === "") {
                alert("상품에 대한 상세 설명을 작성해 주세요.");
                document.getElementById("description").focus();
                e.preventDefault();
                return false;
            }
        });
    }
});