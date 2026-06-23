<?php


if (session_status() == PHP_SESSION_NONE) {
    session_start();
}


require_once __DIR__ . '/../config/db.php'; 

// 최고 관리자 권한 체크 (C0 계정만 허용)
if (!isset($_SESSION['user_cno']) || strtoupper(trim($_SESSION['user_cno'])) !== 'C0') {
    echo "<script>alert('관리자만 접근 가능한 페이지입니다.'); window.location.href='index.php';</script>";
    exit;
}

// 상단 헤더 템플릿 로드
include __DIR__ . '/../includes/header.php';

try {
    // 통계 1. 카테고리별 매물 수 및 거래 실적 분석 (최종거래가 또는 등록가 기준)
    $group_by_sql = "SELECT 
                        CATEGORY, 
                        COUNT(*) AS TOTAL_ITEMS,
                        SUM(CASE WHEN REGEXP_LIKE(TRIM(SELLSTATUS), '거래 완료|판매 완료') THEN NVL(FINALPRICE, PRICE) ELSE 0 END) AS TOTAL_SALES,
                        ROUND(AVG(PRICE), 0) AS AVG_PRICE
                     FROM TP202402646.ITEM
                     GROUP BY CATEGORY
                     ORDER BY TOTAL_SALES DESC, TOTAL_ITEMS DESC";
                     
    $stmt1 = $conn->prepare($group_by_sql);
    $stmt1->execute();
    $category_stats = $stmt1->fetchAll(PDO::FETCH_ASSOC);

    // 통계 2. 지역별 거래 활성화 순위 및 탑 셀러(최다 판매 회원) 정보 조회
    $window_sql = "SELECT 
                    MAIN.REGION_NAME,
                    MAIN.TOTAL_REGIONAL_DEALS,
                    MAIN.TOTAL_REGIONAL_SALES,
                    RANK() OVER (ORDER BY MAIN.TOTAL_REGIONAL_SALES DESC) AS REGION_RANK,
                    NVL(TOP_SELLER.CNO, '-') AS TOP_SELLER_CNO,
                    NVL(TOP_SELLER.NICKNAME, '미등록 회원') AS TOP_SELLER_NICKNAME,
                    NVL(TOP_SELLER.MAX_SELLER_SALES, 0) AS TOP_SELLER_SALES
                   FROM (
                       SELECT 
                           NVL(REGEXP_SUBSTR(TRIM(TRADEPLACE), '^[^ ]+'), '장소 미지정') AS REGION_NAME,
                           COUNT(*) AS TOTAL_REGIONAL_DEALS,
                           SUM(NVL(FINALPRICE, PRICE)) AS TOTAL_REGIONAL_SALES
                       FROM TP202402646.ITEM
                       WHERE REGEXP_LIKE(TRIM(SELLSTATUS), '거래 완료|판매 완료')
                       GROUP BY REGEXP_SUBSTR(TRIM(TRADEPLACE), '^[^ ]+')
                   ) MAIN
                   LEFT JOIN (
                       SELECT 
                           REGION_NAME,
                           CNO,
                           NICKNAME,
                           MAX_SELLER_SALES
                       FROM (
                           SELECT 
                               NVL(REGEXP_SUBSTR(TRIM(i.TRADEPLACE), '^[^ ]+'), '장소 미지정') AS REGION_NAME,
                               TRIM(i.CNO) AS CNO,
                               c.NICKNAME,
                               SUM(NVL(i.FINALPRICE, i.PRICE)) AS MAX_SELLER_SALES,
                               ROW_NUMBER() OVER (
                                   PARTITION BY NVL(REGEXP_SUBSTR(TRIM(i.TRADEPLACE), '^[^ ]+'), '장소 미지정') 
                                   ORDER BY SUM(NVL(i.FINALPRICE, i.PRICE)) DESC
                               ) AS RN
                           FROM TP202402646.ITEM i
                           LEFT JOIN TP202402646.CUSTOMER c ON TRIM(i.CNO) = TRIM(c.CNO)
                           WHERE REGEXP_LIKE(TRIM(i.SELLSTATUS), '거래 완료|판매 완료')
                           GROUP BY NVL(REGEXP_SUBSTR(TRIM(i.TRADEPLACE), '^[^ ]+'), '장소 미지정'), TRIM(i.CNO), c.NICKNAME
                       ) WHERE RN = 1
                   ) TOP_SELLER ON MAIN.REGION_NAME = TOP_SELLER.REGION_NAME
                   ORDER BY REGION_RANK ASC";
                   
    $stmt2 = $conn->prepare($window_sql);
    $stmt2->execute();
    $region_ranks = $stmt2->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    die("통계 데이터 조회 중 오류가 발생했습니다: " . $e->getMessage());
}
?>

<style>
    .dashboard-container { max-width: 1100px; margin: 40px auto; padding: 0 20px; font-family: 'Noto Sans KR', sans-serif; }
    .dashboard-header { display: flex; align-items: center; border-bottom: 2px solid #212529; padding-bottom: 15px; margin-bottom: 30px; }
    .dashboard-title { font-size: 26px; font-weight: bold; color: #212529; margin: 0; }
    .admin-badge { background-color: #dc3545; color: #fff; font-size: 14px; font-weight: bold; padding: 6px 12px; border-radius: 4px; margin-left: 15px; }
    
    .card-box { background-color: #ffffff; border: 1px solid #e9ecef; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.03); margin-bottom: 35px; overflow: hidden; }
    .card-box-header { background-color: #1e293b; color: #ffffff; padding: 15px 20px; font-size: 16px; font-weight: bold; }
    .card-box-body { padding: 20px; }
    .tech-guide { font-size: 13px; color: #6c757d; background-color: #f8f9fa; border-left: 4px solid #ff7e36; padding: 12px; margin-bottom: 20px; border-radius: 0 4px 4px 0; line-height: 1.5; }
    
    .data-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
    .data-table th { background-color: #f1f3f5; color: #495057; font-weight: bold; padding: 12px; border-bottom: 1px solid #dee2e6; }
    .data-table td { padding: 14px 12px; border-bottom: 1px solid #efefef; color: #333; }
    .data-table tr:hover { background-color: #fafbfc; }
    
    /* 순위형 하이라이트 효과 */
    .rank-top-zone { background-color: rgba(255, 126, 54, 0.04) !important; }
    .text-orange { color: #ff7e36 !important; font-weight: bold; }
    .text-bold { font-weight: bold; }
    .badge-rank { display: inline-block; padding: 4px 8px; font-size: 12px; font-weight: bold; border-radius: 4px; border: 1px solid transparent; }
    .badge-gold { background-color: #fff3cd; color: #856404; border-color: #ffeeba; }
    .badge-silver { background-color: #e2e3e5; color: #383d41; border-color: #d6d8db; }
    .badge-bronze { background-color: #f8d7da; color: #721c24; border-color: #f5c6cb; }
    
    .badge-user { background-color: #e3faf2; color: #0b7285; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 13px; display: inline-block; }
</style>

<div class="dashboard-container">
    <div class="dashboard-header">
        <h2 class="dashboard-title">👑 플랫폼 시스템 관리자 대시보드</h2>
        <span class="admin-badge">최고 관리자 전용 (C0)</span>
    </div>

    <div class="card-box">
        <div class="card-box-header">📦 카테고리별 거래 활성화 분석 (그룹 함수 통계)</div>
        <div class="card-box-body">
            
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th>카테고리명</th>
                        <th style="text-align: center;">총 등록 물품 수</th>
                        <th style="text-align: right;">실제 누적 거래액 (최종 거래가 기준)</th>
                        <th style="text-align: right;">카테고리 내 평균 등록가</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($category_stats)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: #868e96; padding: 40px 0;">집계 가능한 매물 데이터가 존재하지 않습니다.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($category_stats as $stat): ?>
                            <tr>
                                <td class="text-bold">📁 <?php echo htmlspecialchars($stat['CATEGORY']); ?></td>
                                <td style="text-align: center; color: #228be6; font-weight: bold;"><?php echo number_format($stat['TOTAL_ITEMS']); ?> 건</td>
                                <td style="text-align: right;" class="text-orange"><?php echo number_format($stat['TOTAL_SALES']); ?> 원</td>
                                <td style="text-align: right; color: #666;"><?php echo number_format($stat['AVG_PRICE']); ?> 원</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-box">
        <div class="card-box-header">📍 지역별 거래 활성화 및 최다 판매 고객 분석 (윈도우 분석 함수)</div>
        <div class="card-box-body">
            
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="text-align: center; width: 110px;">전체 순위</th>
                        <th>거래 거점 지역</th>
                        <th style="text-align: center;">성사된 총 거래 건수</th>
                        <th style="text-align: right;">지역 누적 거래액</th>
                        <th style="text-align: right; padding-right: 20px;">지역 내 최다 판매 고객 [닉네임(ID)]</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($region_ranks)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #868e96; padding: 40px 0;">거래 프로세스가 완료된 내역이 없어 랭킹 데이터가 비어 있습니다.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($region_ranks as $rank): ?>
                            <?php 
                                $is_top_three = ($rank['REGION_RANK'] <= 3); 
                                $row_class = $is_top_three ? 'rank-top-zone' : '';
                            ?>
                            <tr class="<?php echo $row_class; ?>">
                                <td style="text-align: center;">
                                    <?php if ($rank['REGION_RANK'] == 1): ?>
                                        <span class="badge-rank badge-gold">🥇 1위</span>
                                    <?php elseif ($rank['REGION_RANK'] == 2): ?>
                                        <span class="badge-rank badge-silver">🥈 2위</span>
                                    <?php elseif ($rank['REGION_RANK'] == 3): ?>
                                        <span class="badge-rank badge-bronze">🥉 3위</span>
                                    <?php else: ?>
                                        <span style="font-weight: 500; color: #666;"><?php echo $rank['REGION_RANK']; ?>위</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-bold">📍 <?php echo htmlspecialchars($rank['REGION_NAME']); ?></td>
                                <td style="text-align: center; color: #228be6; font-weight: bold;"><?php echo number_format($rank['TOTAL_REGIONAL_DEALS']); ?> 건</td>
                                <td style="text-align: right;" class="text-orange"><?php echo number_format($rank['TOTAL_REGIONAL_SALES']); ?> 원</td>
                                <td style="text-align: right; padding-right: 20px;">
                                    <span class="badge-user">
                                        👤 <?php echo htmlspecialchars($rank['TOP_SELLER_NICKNAME']); ?>(<?php echo htmlspecialchars($rank['TOP_SELLER_CNO']); ?>)
                                    </span> 
                                    <span style="font-size: 13px; color: #666; font-weight: 500;">(<?php echo number_format($rank['TOP_SELLER_SALES']); ?>원)</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
include __DIR__ . '/../includes/footer.php'; 
?>