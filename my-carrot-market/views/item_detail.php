<?php
/**
 
 * 중고 물품 상세 정보 조회 및 거래 제안/채팅 연동 페이지
 */
require_once '../config/db.php';

$my_cno = isset($_SESSION['user_cno']) ? trim($_SESSION['user_cno']) : '';
$seller_cno = isset($_GET['cno']) ? trim($_GET['cno']) : '';
$item_no    = isset($_GET['itemno']) ? intval($_GET['itemno']) : 0;

if (empty($seller_cno) || $item_no <= 0) {
    echo "<script>alert('잘못된 접근입니다.'); window.location.href='index.php';</script>";
    exit;
}

try {

    // 상품 상세 정보와 판매자 지역/닉네임 정보 조회 (이미지 존재 여부 체크 포함)
    $sql = "SELECT TRIM(i.CNO) AS ITEM_SELLER_CNO, i.ITEMNO, i.TITLE, i.DESCRIPTION, i.CATEGORY, i.PRICE, i.TRADEPLACE, i.SELLSTATUS, i.FINALPRICE,
                   c.NICKNAME AS SELLER_NICKNAME, c.REGION AS SELLER_REGION, 
                   TO_CHAR(i.REGDATETIME, 'YYYY-MM-DD HH24:MI') AS REGDATETIME_FORMAT,
                   DBMS_LOB.GETLENGTH(i.PIC1) AS LEN_PIC1,
                   DBMS_LOB.GETLENGTH(i.PIC2) AS LEN_PIC2,
                   DBMS_LOB.GETLENGTH(i.PIC3) AS LEN_PIC3
            FROM TP202402646.ITEM i 
            INNER JOIN TP202402646.CUSTOMER c ON TRIM(i.CNO) = TRIM(c.CNO) 
            WHERE TRIM(i.CNO) = TRIM(:seller_cno) AND i.ITEMNO = :item_no";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([
        'seller_cno' => $seller_cno,
        'item_no'    => $item_no
    ]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$item) { 
        echo "<script>alert('상품을 찾을 수 없습니다.'); window.location.href='index.php';</script>"; 
        exit; 
    }

    // 🎯 [추가 요구사항] 현재 사용자가 이미 구매요청을 보낸 매물인지 확인하는 정합성 체크 로직
    $already_requested = false;
    if (!empty($my_cno)) {
        $req_chk_sql = "SELECT COUNT(*) FROM TP202402646.PURCHASEREQ 
                        WHERE TRIM(REQUESTCNO) = TRIM(:my_cno) 
                          AND TRIM(CNO) = TRIM(:seller_cno) 
                          AND ITEMNO = :item_no";
        $chk_stmt = $conn->prepare($req_chk_sql);
        $chk_stmt->execute([
            ':my_cno'     => $my_cno,
            ':seller_cno' => $seller_cno,
            ':item_no'    => $item_no
        ]);
        if ($chk_stmt->fetchColumn() > 0) {
            $already_requested = true;
        }
    }

} catch (PDOException $e) { 
    die("데이터 바인딩 실패: " . $e->getMessage()); 
}

include_once '../includes/header.php';
?>

<style>
    
    body {
        padding-bottom: 80px !important;
    }

 
    .inline-action-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #f8f9fa;
        padding: 15px 20px;
        border-radius: 8px;
        margin: 18px 0;
        border: 1px solid #e9ecef;
    }
    .inline-price {
        font-size: 20px;
        font-weight: bold;
        color: #ff7e36;
    }
    .inline-buttons a {
        display: inline-block;
        text-decoration: none;
        padding: 9px 18px;
        border-radius: 6px;
        font-weight: bold;
        font-size: 14px;
        transition: all 0.15s ease-in-out;
    }
    .btn-chat { background: #ff7e36; color: #fff; border: 1px solid #ff7e36; }
    .btn-chat:hover { background: #e86c23; }
    .btn-edit { background: #ffffff; color: #495057; border: 1px solid #ced4da; margin-right: 6px; }
    .btn-edit:hover { background: #f1f3f5; }
    .btn-delete { background: #fff5f5; color: #c92a2a; border: 1px solid #ffc9c9; }
    .btn-delete:hover { background: #ffe3e3; }
</style>

<div class="detail-wrapper" style="max-width: 680px; margin: 40px auto; background: #fff; padding: 20px; border: 1px solid #e9ecef; border-radius: 12px;">
    
    <?php
    // 등록된 이미지 수집 구문
    $valid_pics = [];
    for ($i = 1; $i <= 3; $i++) {
        $len_key = "LEN_PIC" . $i;
        if (isset($item[$len_key]) && (int)$item[$len_key] > 0) {
            $valid_pics[] = $i;
        }
    }
    ?>

    <div style="display: flex; flex-direction: column; margin-bottom: 25px;">
        <div class="main-image-container" style="width: 100%; aspect-ratio: 16/10; border-radius: 12px; overflow: hidden; border: 1px solid #e9ecef; background: transparent; display: flex; justify-content: center; align-items: center; margin-bottom: 12px;">
            <?php if (!empty($valid_pics)): ?>
                <img id="mainImage" src="get_image.php?cno=<?php echo urlencode(trim($item['ITEM_SELLER_CNO'])); ?>&itemno=<?php echo $item_no; ?>&pic=<?php echo $valid_pics[0]; ?>" 
                    alt="상품 메인 이미지" 
                    style="width: 100%; height: 100%; object-fit: contain; display: block;">
            <?php else: ?>
                <div style="color: #adb5bd; font-size: 14px; text-align: center;">
                    <span>📷 등록된 상품 사진이 없습니다.</span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (count($valid_pics) > 1): ?>
            <div class="thumbnail-container" style="display: flex; gap: 10px; justify-content: flex-start;">
                <?php foreach ($valid_pics as $index => $pic_idx): ?>
                    <div class="thumbnail-item" 
                        onclick="changeMainImage(this, 'get_image.php?cno=<?php echo urlencode(trim($item['ITEM_SELLER_CNO'])); ?>&itemno=<?php echo $item_no; ?>&pic=<?php echo $pic_idx; ?>')" 
                        style="width: 65px; height: 65px; border-radius: 8px; overflow: hidden; border: 2px solid <?php echo $index === 0 ? '#ff7e36' : '#e9ecef'; ?>; background: transparent; cursor: pointer; transition: border-color 0.15s; display: flex; justify-content: center; align-items: center;">
                        <img src="get_image.php?cno=<?php echo urlencode(trim($item['ITEM_SELLER_CNO'])); ?>&itemno=<?php echo $item_no; ?>&pic=<?php echo $pic_idx; ?>" 
                            alt="썸네일 사진" 
                            style="width: 100%; height: 100%; object-fit: contain; display: block;">
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <section class="seller-profile-bar" style="display: flex; justify-content: space-between; align-items: center; padding: 15px 0; border-bottom: 1px solid #e9ecef;">
        <div class="seller-info-left" style="display: flex; align-items: center; gap: 12px;">
            <div class="seller-avatar" style="width: 44px; height: 44px; background: #eaebee; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-size: 20px;">👤</div>
            <div class="seller-text-meta">
                <h3 class="seller-nickname" style="margin: 0; font-size: 15px; font-weight: bold;"><?php echo htmlspecialchars($item['SELLER_NICKNAME']); ?></h3>
                <span class="seller-location" style="font-size: 12px; color: #868e96;">📍 <?php echo htmlspecialchars($item['SELLER_REGION']); ?></span>
            </div>
        </div>
    </section>

    <div class="inline-action-bar">
        <div class="inline-price">
            <?php echo number_format($item['PRICE']); ?>원
        </div>
        <div class="inline-buttons">
            <?php
            if ($my_cno !== '' && $my_cno === $item['ITEM_SELLER_CNO']) {
                echo '<a href="item_edit.php?cno='.urlencode(trim($item['ITEM_SELLER_CNO'])).'&itemno='.$item_no.'" class="btn-edit">게시글 수정</a>';
                echo '<a href="item_delete.php?cno='.urlencode(trim($item['ITEM_SELLER_CNO'])).'&itemno='.$item_no.'" onclick="return confirm(\'정말 삭제하시겠습니까?\')" class="btn-delete">삭제</a>';
            } else {
                if (trim($item['SELLSTATUS']) === '예약 중') {
                    echo '<span style="font-size:13px; color:#d97706; font-weight:bold; margin-right:10px;">🔒 거래 중</span>';
                    echo '<a href="javascript:void(0);" style="background:#9ca3af; color:#fff; border:1px solid #9ca3af; cursor:not-allowed; opacity:0.6;">구매 불가</a>';
                } else {
                    // 🎯 [수정] 이미 구매 요청한 물건인 경우 alert을 띄우고 페이지 이동을 막도록 삼항식 조건 분기 처리
                    if ($already_requested) {
                        echo '<a href="javascript:void(0);" onclick="alert(\'이미 구매요청한 물건입니다.\');" class="btn-chat">채팅하기</a>';
                    } else {
                        echo '<a href="purchase_req_form.php?itemno='.$item_no.'&cno='.urlencode(trim($item['ITEM_SELLER_CNO'])).'" class="btn-chat">채팅하기</a>';
                    }
                }
            }
            ?>
        </div>
    </div>

    <section class="item-body-content" style="padding: 10px 0;">
        <h1 class="detail-item-title" style="font-size: 24px; font-weight: bold; margin-bottom: 10px; color:#212529; display: flex; align-items: center; gap: 10px;">
            <?php
            $status = trim($item['SELLSTATUS']);
            $badge_class = 'badge-sale';
            if ($status === '예약 중') $badge_class = 'badge-reserve';
            if ($status === '거래 완료' || $status === '판매 완료') $badge_class = 'badge-done';
            ?>
            <span class="status-badge <?php echo $badge_class; ?>" style="font-size: 13px; padding: 4px 10px; border-radius: 6px;">
                <?php echo htmlspecialchars($status); ?>
            </span>
            <span><?php echo htmlspecialchars($item['TITLE']); ?></span>
        </h1>

        <div class="detail-item-category-time" style="font-size: 13px; color: #868e96; margin-bottom: 20px;">
            <span><?php echo htmlspecialchars($item['CATEGORY']); ?></span> • <span><?php echo htmlspecialchars($item['REGDATETIME_FORMAT']); ?></span>
        </div>
        
        <?php if (!empty($item['TRADEPLACE'])): ?>
            <div class="detail-trade-place" style="font-size: 14px; background: #f8f9fa; padding: 12px 16px; border: 1px solid #e9ecef; border-radius: 8px; margin-bottom: 20px;">
                📍 <b>거래 희망 장소:</b> <?php echo htmlspecialchars($item['TRADEPLACE']); ?>
                <div id="kakao-map" style="width: 100%; height: 300px; margin-top: 12px; border-radius: 8px; border: 1px solid #ccd1d7; z-index: 1;"></div>
            </div>
        <?php endif; ?>

        <div class="detail-item-description" style="font-size: 16px; line-height: 1.6; white-space: pre-wrap; color:#333;"><?php echo nl2br(htmlspecialchars($item['DESCRIPTION'])); ?></div>
    </section>
</div>

<script type="text/javascript" src="//dapi.kakao.com/v2/maps/sdk.js?appkey=af01f8944e57e192fef157c64dfb658a&libraries=services"></script>

<script>
function changeMainImage(thumbnailDiv, src) {
    document.getElementById('mainImage').src = src;
    const thumbnails = document.querySelectorAll('.thumbnail-item');
    thumbnails.forEach(thumb => { thumb.style.borderColor = '#e9ecef'; });
    thumbnailDiv.style.borderColor = '#ff7e36';
}

document.addEventListener("DOMContentLoaded", function() {
    var tradePlace = "<?php echo isset($item['TRADEPLACE']) ? addslashes($item['TRADEPLACE']) : ''; ?>";
    if (!tradePlace) return;

    var mapContainer = document.getElementById('kakao-map');
    if (!mapContainer) return;

    var mapOption = {
        center: new kakao.maps.LatLng(36.3621, 127.3563),
        level: 3 
    };  

    var map = new kakao.maps.Map(mapContainer, mapOption); 
    var geocoder = new kakao.maps.services.Geocoder();

    geocoder.addressSearch(tradePlace, function(result, status) {
        if (status === kakao.maps.services.Status.OK) {
            var coords = new kakao.maps.LatLng(result[0].y, result[0].x);
            var marker = new kakao.maps.Marker({ map: map, position: coords });
            var infowindow = new kakao.maps.InfoWindow({
                content: '<div style="width:150px;text-align:center;padding:6px 0;font-size:12px;color:#333;font-weight:bold;">거래 희망 장소</div>'
            });
            infowindow.open(map, marker);
            map.setCenter(coords);
        } else {
            var ps = new kakao.maps.services.Places(); 
            ps.keywordSearch(tradePlace, function(data, status) {
                if (status === kakao.maps.services.Status.OK) {
                    var coords = new kakao.maps.LatLng(data[0].y, data[0].x);
                    var marker = new kakao.maps.Marker({ map: map, position: coords });
                    var infowindow = new kakao.maps.InfoWindow({
                        content: '<div style="width:150px;text-align:center;padding:6px 0;font-size:12px;color:#333;font-weight:bold;">거래 희망 장소</div>'
                    });
                    infowindow.open(map, marker);
                    map.setCenter(coords);
                }
            });
        }
    }); 
});
</script>

<?php 

include_once '../includes/footer.php'; 
?>