<?php

require_once '../config/db.php';

if (!isset($_SESSION['user_cno'])) {
    echo "<script>alert('로그인 후 이용 가능합니다.'); window.location.href='login.php';</script>";
    exit;
}

$my_cno = trim($_SESSION['user_cno']);
$itemno = isset($_GET['itemno']) ? intval($_GET['itemno']) : 0;
$owner_cno = isset($_GET['cno']) ? trim($_GET['cno']) : '';

// 게시글 소유권 권한 검증
if ($owner_cno !== $my_cno) {
    echo "<script>alert('본인의 글만 수정할 수 있습니다.'); window.location.href='index.php';</script>";
    exit;
}

$categories = ['디지털기기', '캠핑/레저', '도서', '가구/인테리어', '패션잡화', '주방용품', '생활가전', '유아용품', '반려동물용품', '스포츠'];

/**
 * 거주지역 컨텍스트와 관계없이 전국구 키워드를 자동으로 인식하는 주소 추출 함수
 */
function getFullAddress($regionContext, $keyword) {
    
    $api_key = '444ad10cc767c97fe01cced6a23f90d4'; 

   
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
        
        // 검색 결과가 있다면 즉시 정제된 도로명/지번 주소를 반환합니다.
        if (!empty($documents)) {
            return !empty($documents[0]['road_address_name']) ? $documents[0]['road_address_name'] : $documents[0]['address_name'];
        }
    }
    
   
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

// 카카오 주소 추출 함수 정의
try {

    // 수정을 위해 기존 상품 텍스트 정보 및 등록 이미지 파일의 용량(바이트 크기) 체크
    $select_sql = "SELECT TITLE, PRICE, DESCRIPTION, CATEGORY, TRADEPLACE, SELLSTATUS,
                          DBMS_LOB.GETLENGTH(PIC1) AS LEN_PIC1,
                          DBMS_LOB.GETLENGTH(PIC2) AS LEN_PIC2,
                          DBMS_LOB.GETLENGTH(PIC3) AS LEN_PIC3
                   FROM TP202402646.ITEM 
                   WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
    $stmt = $conn->prepare($select_sql);
    $stmt->execute([':cno' => $my_cno, ':itemno' => $itemno]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        echo "<script>alert('존재하지 않는 매물입니다.'); window.location.href='index.php';</script>";
        exit;
    }
} catch (PDOException $e) {
    die("데이터 조회 실패: " . $e->getMessage());
}

// POST 데이터 변경 사항 적용 시작
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $price = intval($_POST['price']);
    $category = trim($_POST['category']);
    $tradeplace = trim($_POST['tradeplace']);
    $description = trim($_POST['description']);
    $sellstatus = trim($_POST['sellstatus']);
    $delete_pics = isset($_POST['delete_pics']) ? $_POST['delete_pics'] : [];


    // 거래 장소 수정 시 주소 재정제 처리
    if (!empty($tradeplace)) {
        try {
            $user_stmt = $conn->prepare("SELECT REGION FROM TP202402646.CUSTOMER WHERE TRIM(CNO) = :cno");
            $user_stmt->execute([':cno' => $my_cno]);
            $user_reg = $user_stmt->fetchColumn();
            $region_context = ($user_reg && $user_reg !== '지정 안 됨') ? trim($user_reg) : '';
            $fullAddress = getFullAddress($region_context, $tradeplace);
            if ($fullAddress) { $tradeplace = $fullAddress; }
        } catch (Exception $ex) {}
    }

    try {
       
        $oci_conn = oci_connect($db_user, $db_pass, "$db_host:$db_port/$db_sid", 'UTF8');

        // 1차: 일반 텍스트 정보 업데이트 처리
        $update_text_sql = "UPDATE TP202402646.ITEM 
                            SET TITLE = :title, PRICE = :price, CATEGORY = :category, 
                                TRADEPLACE = :tradeplace, DESCRIPTION = :description, SELLSTATUS = :sellstatus
                            WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
        $text_stmt = oci_parse($oci_conn, $update_text_sql);
        
        oci_bind_by_name($text_stmt, ':title', $title);
        oci_bind_by_name($text_stmt, ':price', $price);
        oci_bind_by_name($text_stmt, ':category', $category);
        oci_bind_by_name($text_stmt, ':tradeplace', $tradeplace);
        oci_bind_by_name($text_stmt, ':description', $description);
        oci_bind_by_name($text_stmt, ':sellstatus', $sellstatus);
        oci_bind_by_name($text_stmt, ':cno', $my_cno);
        oci_bind_by_name($text_stmt, ':itemno', $itemno);
        
        oci_execute($text_stmt, OCI_NO_AUTO_COMMIT);
        oci_free_statement($text_stmt);

        // 2차: 이미지 루프 순회 (삭제 체크박스 또는 교체 업로드 분기 파일 제어)
        for ($i = 1; $i <= 3; $i++) {
            $file_key = "pic" . $i;

            // 삭제 옵션이 선택된 경우 해당 BLOB 필드를 NULL로 비움
            if (in_array($i, $delete_pics)) {
                $delete_blob_sql = "UPDATE TP202402646.ITEM SET PIC{$i} = NULL WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
                $del_blob_stmt = oci_parse($oci_conn, $delete_blob_sql);
                oci_bind_by_name($del_blob_stmt, ':cno', $my_cno);
                oci_bind_by_name($del_blob_stmt, ':itemno', $itemno);
                oci_execute($del_blob_stmt, OCI_NO_AUTO_COMMIT);
                oci_free_statement($del_blob_stmt);
            }

            // 새로운 이미지 파일이 업로드된 경우 기존 영역 초기화 후 재기록
            elseif (isset($_FILES[$file_key]) && $_FILES[$file_key]['error'] === UPLOAD_ERR_OK) {
                
                $update_blob_sql = "UPDATE TP202402646.ITEM SET PIC{$i} = EMPTY_BLOB() WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno RETURNING PIC{$i} INTO :blobdata";
                $blob_stmt = oci_parse($oci_conn, $update_blob_sql);
                
                $lob = oci_new_descriptor($oci_conn, OCI_D_LOB);
                
                oci_bind_by_name($blob_stmt, ':cno', $my_cno);
                oci_bind_by_name($blob_stmt, ':itemno', $itemno);
                oci_bind_by_name($blob_stmt, ':blobdata', $lob, -1, OCI_B_BLOB);
                
                oci_execute($blob_stmt, OCI_NO_AUTO_COMMIT);
                $lob->savefile($_FILES[$file_key]['tmp_name']);
                
                oci_free_descriptor($lob);
                oci_free_statement($blob_stmt);
            }
        }

        oci_commit($oci_conn);
        oci_close($oci_conn);

        echo "<script>alert('상품 정보 및 사진 설정이 반영되었습니다.'); window.location.href='item_detail.php?cno=" . urlencode($my_cno) . "&itemno=" . $itemno . "';</script>";
        exit;
    } catch (Exception $e) {
        die("수정 실패: " . $e->getMessage());
    }
}

include_once '../includes/header.php';
?>

<div class="container" style="max-width: 600px; margin: 30px auto; padding: 20px; background: #fff; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
    <h2 style="border-bottom: 2px solid #ff7e36; padding-bottom: 10px; margin-bottom: 20px;">✏️ 상품 정보 수정</h2>
    <form action="item_edit.php?cno=<?php echo urlencode($my_cno); ?>&itemno=<?php echo $itemno; ?>" method="POST" enctype="multipart/form-data">
        <div class="form-group" style="margin-bottom: 15px;"><label style="display:block; margin-bottom:5px; font-weight:bold;">글 제목</label><input type="text" name="title" value="<?php echo htmlspecialchars($item['TITLE']); ?>" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px;"></div>
        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">판매 상태</label>
            <select name="sellstatus" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; background:#fff;">
                <option value="판매 중" <?php echo trim($item['SELLSTATUS']) === '판매 중' ? 'selected' : ''; ?>>판매 중</option>
                <option value="예약 중" <?php echo trim($item['SELLSTATUS']) === '예약 중' ? 'selected' : ''; ?>>예약 중</option>
                <option value="거래 완료" <?php echo trim($item['SELLSTATUS']) === '거래 완료' ? 'selected' : ''; ?>>거래 완료</option>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 15px;">
            <label style="display:block; margin-bottom:5px; font-weight:bold;">카테고리</label>
            <select name="category" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; background:#fff;">
                <?php 
                foreach($categories as $cat) {
                    $selected = (trim($item['CATEGORY']) === $cat) ? 'selected' : '';
                    echo "<option value='$cat' $selected>$cat</option>";
                }
                ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 15px;"><label style="display:block; margin-bottom:5px; font-weight:bold;">가격 (원)</label><input type="number" name="price" value="<?php echo htmlspecialchars($item['PRICE']); ?>" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px;"></div>
        <div class="form-group" style="margin-bottom: 15px;"><label style="display:block; margin-bottom:5px; font-weight:bold;">거래 희망 장소</label><input type="text" name="tradeplace" value="<?php echo htmlspecialchars($item['TRADEPLACE'] ?? ''); ?>" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px;"></div>
        <div class="form-group" style="margin-bottom: 15px;"><label style="display:block; margin-bottom:5px; font-weight:bold;">설명</label><textarea name="description" rows="6" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; resize:none;"><?php echo htmlspecialchars($item['DESCRIPTION']); ?></textarea></div>
        
        <div class="form-group" style="margin-bottom: 20px; background: #fafafa; padding: 15px; border-radius: 6px; border: 1px dashed #ddd;">
            <label style="display:block; margin-bottom:5px; font-weight:bold; color: #555;">📷 이미지 설정 및 변경 (미리보기 확인)</label>
            <?php for($i = 1; $i <= 3; $i++): ?>
                <div style="margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #eee;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <span style="font-size:12px; font-weight:bold; color:#666;">[사진 <?php echo $i; ?> 현재 상태]</span>
                        <label style="font-size:12px; color:#c92a2a; font-weight:bold; cursor:pointer;"><input type="checkbox" name="delete_pics[]" value="<?php echo $i; ?>"> 🗑️ 사진 삭제</label>
                    </div>
                    <div style="width: 85px; height: 85px; background: #e9ecef; border-radius: 6px; overflow: hidden; margin-bottom: 8px; border: 1px solid #cbd5e0;">
                        <img id="prev_img_<?php echo $i; ?>" src="get_image.php?cno=<?php echo urlencode($my_cno); ?>&itemno=<?php echo $itemno; ?>&pic=<?php echo $i; ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
                    </div>
                    <input type="file" name="pic<?php echo $i; ?>" accept="image/*" style="font-size:12px;" onchange="previewFileImage(this, <?php echo $i; ?>)">
                </div>
            <?php endfor; ?>
        </div>
        <button type="submit" style="width:100%; background:#ff7e36; color:#fff; padding:12px; border:none; border-radius:4px; font-size:16px; font-weight:bold; cursor:pointer;">수정 완료</button>
    </form>
</div>

<script>
function previewFileImage(input, index) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('prev_img_' + index).src = e.target.result;
        }
        reader.readAsDataURL(input.files[0]);
    }
}
</script>
<?php include_once '../includes/footer.php'; ?>