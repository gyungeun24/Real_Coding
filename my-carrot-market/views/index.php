<?php

require_once '../config/db.php'; 

try {
    // 판매 완료 및 거래 완료된 상품을 제외하고 최신 등록순으로 물건 조회
    $sql = "SELECT TRIM(CNO) AS CNO_TEXT, ITEMNO, TITLE, DESCRIPTION, CATEGORY, PRICE, TRADEPLACE, SELLSTATUS,
                   TO_CHAR(REGDATETIME, 'YYYY-MM-DD') AS REGDATE_TEXT
            FROM TP202402646.ITEM 
            WHERE SELLSTATUS NOT IN ('거래 완료', '판매 완료') 
            ORDER BY REGDATETIME DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    die("상품 목록을 불러오는 중 오류가 발생했습니다: " . $e->getMessage());
}

include_once '../includes/header.php';
?>

<style>
    .item-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important; 
        gap: 30px 20px !important;
        align-items: start !important;
    }

    .item-card-link {
        display: block !important;
        text-decoration: none !important;
        color: inherit !important;
    }

    .item-card {
        display: flex !important;
        flex-direction: column !important;
        background-color: #ffffff !important;
        border-radius: 12px !important;
        overflow: hidden !important;
        height: 340px !important; 
        border: 1px solid #e9ecef !important;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03) !important;
        box-sizing: border-box !important;
    }

    .item-thumbnail {
        width: 100% !important;
        height: 220px !important; 
        background-color: #f8f9fa !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        overflow: hidden !important;
        border-bottom: 1px solid #f1f3f5 !important;
        box-sizing: border-box !important;
    }

    .item-thumbnail img {
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important; 
        display: block !important;
    }

    .item-info {
        padding: 12px !important;
        height: 120px !important; 
        display: flex !important;
        flex-direction: column !important;
        box-sizing: border-box !important;
    }

    .item-title {
        font-size: 15px !important;
        font-weight: 500 !important;
        color: #212529 !important;
        line-height: 1.4 !important;
        margin: 0 0 4px 0 !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important; 
    }

    .item-meta {
        font-size: 13px !important;
        color: #868e96 !important;
        margin-bottom: auto !important; 
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
    }

    .item-price {
        font-size: 16px !important;
        font-weight: bold !important;
        color: #ff7e36 !important;
        margin-top: auto !important; 
    }

    .register-box-card {
        height: 340px !important;
        min-height: 340px !important;
        border: 2px dashed #ccd1d7 !important;
        background-color: #fafbfc !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        box-sizing: border-box !important;
    }

    @media (max-width: 1024px) {
        .item-grid { grid-template-columns: repeat(3, 1fr) !important; }
    }
    @media (max-width: 768px) {
        .item-grid { grid-template-columns: repeat(2, 1fr) !important; gap: 20px 12px !important; }
        .item-card, .register-box-card { height: 290px !important; }
        .item-thumbnail { height: 180px !important; }
        .item-info { height: 110px !important; }
    }
    @media (max-width: 480px) {
        .item-grid { grid-template-columns: repeat(1, 1fr) !important; }
    }
</style>

<div class="main-container">
    <section class="main-intro">
        <h2>믿을 만한 <br>중고거래</h2>
        <p>동네 주민들과 가깝고 따뜻한 거래를 지금 경험해보세요.</p>
    </section>

    <section class="item-section">
        <h3 class="section-title">최근 등록된 매물</h3>
        
        <div class="item-grid">
            <a href="item_register.php" class="item-card-link register-card-link">
                <article class="item-card register-box-card">
                    <div class="register-plus-box">
                        <span class="plus-icon">+</span>
                        <span class="plus-text">내 물건 판매하기</span>
                    </div>
                </article>
            </a>

            <?php if (!empty($items)): ?>
                <?php foreach ($items as $item): ?>
                    <?php $clean_cno = trim($item['CNO_TEXT']); ?>
                    <a href="item_detail.php?cno=<?php echo urlencode($clean_cno); ?>&itemno=<?php echo urlencode($item['ITEMNO']); ?>" class="item-card-link">
                        <article class="item-card">
                            <div class="item-thumbnail">
                                <img src="get_image.php?cno=<?php echo urlencode($clean_cno); ?>&itemno=<?php echo $item['ITEMNO']; ?>&pic=1" 
                                     alt="상품 이미지">
                            </div>
                            
                            <div class="item-info">
                                <h4 class="item-title">
                                    <?php if(trim($item['SELLSTATUS']) === '예약 중'): ?>
                                        <span style="background: #228be6; color:#fff; font-size:11px; padding:2px 5px; border-radius:3px; margin-right:3px;">예약중</span>
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars($item['TITLE']); ?>
                                </h4>
                                <div class="item-meta">
                                    <span class="item-location"><?php echo htmlspecialchars($item['TRADEPLACE'] ? $item['TRADEPLACE'] : '지역 정보 없음'); ?></span>
                                    <span class="item-dot">•</span>
                                    <span class="item-date"><?php echo htmlspecialchars($item['REGDATE_TEXT']); ?></span>
                                </div>
                                <div class="item-price"><?php echo number_format($item['PRICE']); ?>원</div>
                            </div>
                        </article>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php include_once '../includes/footer.php'; ?>