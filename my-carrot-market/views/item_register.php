<?php

require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인이 필요한 서비스입니다. 로그인 후 글쓰기를 이용해 주세요.'); location.href='login.php';</script>";
    exit;
}

$current_user = trim($_SESSION['user_cno']);
$error_msg = "";

/**
 * 카카오 로컬 키워드 검색 API를 호출하여 입력 장소명을 실제 주소로 가공하는 함수
 */
function getFullAddress($regionContext, $keyword) {
    
    $api_key = '444ad10cc767c97fe01cced6a23f90d4'; 

    // 1차 검색: 전국 기준으로 가장 유명한 장소를 우선 매칭하기 위해 키워드 단독 검색 진행
    $url = "https://dapi.kakao.com/v2/local/search/keyword.json?query=" . urlencode($keyword) . "&size=1";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: KakaoAK " . $api_key
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        $result = json_decode($response, true);
        $documents = $result['documents'] ?? [];
        
        // 도로명 주소가 있으면 우선 반환하고 없으면 지번 주소 반환
        if (!empty($documents)) {
            return !empty($documents[0]['road_address_name']) ? $documents[0]['road_address_name'] : $documents[0]['address_name'];
        }
    }
    
    // 2차 검색(Fallback): 모호한 단어일 경우 사용자의 거주 지역 컨텍스트를 조합하여 주변 범위 재검색
    if (!empty($regionContext) && $regionContext !== '지정 안 됨') {
        $combinedQuery = trim($regionContext . " " . $keyword);
        $urlFallback = "https://dapi.kakao.com/v2/local/search/keyword.json?query=" . urlencode($combinedQuery) . "&size=1";
        
        $ch2 = curl_init();
        curl_setopt($ch2, CURLOPT_URL, $urlFallback);
        curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch2, CURLOPT_HTTPHEADER, [
            "Authorization: KakaoAK " . $api_key
        ]);
        
        $response2 = curl_exec($ch2);
        $httpCode2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        curl_close($ch2);
        
        if ($httpCode2 === 200) {
            $result2 = json_decode($response2, true);
            $documents2 = $result2['documents'] ?? [];
            if (!empty($documents2)) {
                return !empty($documents2[0]['road_address_name']) ? $documents2[0]['road_address_name'] : $documents2[0]['address_name'];
            }
        }
    }
    
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = trim($_POST['title']);
    $category    = trim($_POST['category']);
    $price       = intval($_POST['price']);
    $tradeplace  = trim($_POST['tradeplace']);
    $description = trim($_POST['description']);


    // 거래 희망 장소가 기입된 경우 카카오 로컬 API를 통해 주소 보정 수행
    if (!empty($tradeplace)) {
        try {
            $user_stmt = $conn->prepare("SELECT REGION FROM TP202402646.CUSTOMER WHERE TRIM(CNO) = :cno");
            $user_stmt->execute([':cno' => $current_user]);
            $user_reg = $user_stmt->fetchColumn();
            $region_context = ($user_reg && $user_reg !== '지정 안 됨') ? trim($user_reg) : '';
            $fullAddress = getFullAddress($region_context, $tradeplace);
            if ($fullAddress) { $tradeplace = $fullAddress; }
        } catch (Exception $ex) {}
    }

    
if (!empty($title) && !empty($category) && $price >= 0) {
    try {
        $oci_conn = oci_connect($db_user, $db_pass, "$db_host:$db_port/$db_sid", 'UTF8');

        // 단일 상품 번호(ITEMNO) 채번
        $seq_sql = "SELECT NVL(MAX(ITEMNO), 0) + 1 AS NEXT_NO FROM TP202402646.ITEM WHERE TRIM(CNO) = :cno";
        $oraParseNo = oci_parse($oci_conn, $seq_sql);
        oci_bind_by_name($oraParseNo, ':cno', $current_user);
        oci_execute($oraParseNo);
        $seq_row = oci_fetch_array($oraParseNo, OCI_ASSOC);
        $next_item_no = $seq_row['NEXT_NO'];
        oci_free_statement($oraParseNo);

        // 파일 업로드 여부 체크 및 동적 RETURNING 구조 생성
        $blob_targets = [];
        $returning_clauses = [];
        $into_clauses = [];

        for ($i = 1; $i <= 3; $i++) {
            if (isset($_FILES["pic{$i}"]) && $_FILES["pic{$i}"]['error'] === UPLOAD_ERR_OK) {
                $blob_targets[$i] = "EMPTY_BLOB()";
                $returning_clauses[] = "PIC{$i}";
                $into_clauses[] = ":blob{$i}";
            } else {
                $blob_targets[$i] = "NULL"; // 사진이 없으면 명시적으로 NULL 입력
            }
        }

        // INSERT 쿼리 작성
        $insert_sql = "
            INSERT INTO TP202402646.ITEM (
                CNO, ITEMNO, TITLE, DESCRIPTION, CATEGORY, PRICE, TRADEPLACE, REGDATETIME, SELLSTATUS, PIC1, PIC2, PIC3
            ) VALUES (
                :cno, :itemno, :title, :description, :category, :price, :tradeplace, SYSTIMESTAMP, '판매 중', 
                {$blob_targets[1]}, {$blob_targets[2]}, {$blob_targets[3]}
            )
        ";

        // 업로드된 파일이 하나라도 있는 경우에만 RETURNING 절 추가
        if (!empty($returning_clauses)) {
            $insert_sql .= " RETURNING " . implode(', ', $returning_clauses) . " INTO " . implode(', ', $into_clauses);
        }

        $oraParse = oci_parse($oci_conn, $insert_sql);

        
        oci_bind_by_name($oraParse, ':cno', $current_user);
        oci_bind_by_name($oraParse, ':itemno', $next_item_no);
        oci_bind_by_name($oraParse, ':title', $title);
        oci_bind_by_name($oraParse, ':description', $description);
        oci_bind_by_name($oraParse, ':category', $category);
        oci_bind_by_name($oraParse, ':price', $price);
        oci_bind_by_name($oraParse, ':tradeplace', $tradeplace);

        // LOB 디스크립터 선언 및 바인딩 (존재하는 파일만)
        $lobs = [];
        foreach ($blob_targets as $i => $target) {
            if ($target === "EMPTY_BLOB()") {
                $lobs[$i] = oci_new_descriptor($oci_conn, OCI_D_LOB);
                oci_bind_by_name($oraParse, ":blob{$i}", $lobs[$i], -1, OCI_B_BLOB);
            }
        }

        
        $oraExecute = oci_execute($oraParse, OCI_NO_AUTO_COMMIT);

        // 업로드된 실제 이미지가 있다면 파일 스트림 기록
        foreach ($lobs as $i => $lobHandle) {
            $lobHandle->savefile($_FILES["pic{$i}"]['tmp_name']);
        }

        if ($oraExecute) {
            oci_commit($oci_conn);
            
            
            foreach ($lobs as $lobHandle) {
                oci_free_descriptor($lobHandle);
            }
            oci_free_statement($oraParse);
            oci_close($oci_conn);
            
            echo "<script>alert('새로운 당근 상품 정보와 사진들이 업로드되었습니다!'); location.href='index.php';</script>";
            exit;
        } else {
            oci_rollback($oci_conn);
            $error_msg = "업로드 오류가 발생했습니다.";
        }


        } catch (Exception $e) {
            $error_msg = "업로드 실패: " . $e->getMessage();
        }
    } else {
        $error_msg = "글 제목 및 카테고리, 판매 단가를 올바르게 양식에 맞추어 채워주세요.";
    }
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width: 600px; margin: 30px auto; padding: 25px; background: #fff; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
    <h2 style="border-bottom: 2px solid #ff7e36; padding-bottom: 10px; margin-bottom: 20px; color: #212529;">🥕 중고물품 등록</h2>
    
    <?php if(!empty($error_msg)): ?>
        <div style="background: #fff5f5; color: #c92a2a; border: 1px solid #ffc9c9; padding: 12px; border-radius: 4px; margin-bottom: 15px; font-size: 14px;">
            ⚠️ <?php echo htmlspecialchars($error_msg); ?>
        </div>
    <?php endif; ?>

    <form id="registerForm" action="item_register.php" method="POST" enctype="multipart/form-data">
        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">글 제목</label>
            <input type="text" name="title" id="title" placeholder="물품 글 제목을 입력해 주세요." required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px;">
        </div>
        
        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">카테고리</label>
            <select name="category" id="category" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px; background:#fff;">
                <option value="">중고 매물 카테고리 선택</option>
                <option value="디지털기기">디지털기기</option>
                <option value="캠핑/레저">캠핑/레저</option>
                <option value="도서">도서</option>
                <option value="가구/인테리어">가구/인테리어</option>
                <option value="패션잡화">패션잡화</option>
                <option value="주방용품">주방용품</option>
                <option value="생활가전">생활가전</option>
                <option value="유아용품">유아용품</option>
                <option value="반려동물용품">반려동물용품</option>
                <option value="스포츠">스포츠</option>
            </select>
        </div>

        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">가격 (원)</label>
            <input type="number" name="price" id="price" placeholder="₩ 가격을 입력해 주세요. (무료나눔은 0)" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px;">
        </div>

        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">거래 희망 장소</label>
            <input type="text" name="tradeplace" placeholder="예: 궁동 로데오거리 직거래 앞" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px;">
        </div>

        <div class="form-group" style="margin-bottom: 20px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">매물 상세 설명</label>
            <textarea name="description" id="description" rows="7" placeholder="물품 정보를 자세히 적어주세요." required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px; line-height:1.5; resize:none;"></textarea>
        </div>
        
        <div class="form-group" style="margin-bottom: 25px; background: #fafafa; padding: 15px; border-radius: 6px; border: 1px dashed #ff7e36;">
            <label style="display:block; margin-bottom:10px; font-weight:bold; color: #ff7e36;">📷 상품 대표 사진 등록 (최대 3개)</label>
            <div style="margin-bottom: 12px;">
                <span style="font-size:12px; color:#555; display:inline-block; width:55px; font-weight:bold;">대표사진:</span>
                <input type="file" name="pic1" accept="image/*" style="font-size:12px;">
            </div>
            <div style="margin-bottom: 12px;">
                <span style="font-size:12px; color:#555; display:inline-block; width:55px; font-weight:bold;">추가사진1:</span>
                <input type="file" name="pic2" accept="image/*" style="font-size:12px;">
            </div>
            <div>
                <span style="font-size:12px; color:#555; display:inline-block; width:55px; font-weight:bold;">추가사진2:</span>
                <input type="file" name="pic3" accept="image/*" style="font-size:12px;">
            </div>
        </div>

        <button type="submit" style="width:100%; background:#ff7e36; color:#fff; padding:12px; border:none; border-radius:4px; font-size:16px; font-weight:bold; cursor:pointer;">작성 완료 및 상점 발행</button>
    </form>
</div>

<script src="../public/js/item_register.js"></script>
<?php include_once __DIR__ . '/../includes/footer.php'; ?>