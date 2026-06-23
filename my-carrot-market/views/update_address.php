<?php

// 데이터베이스 커넥션 및 가상 스케줄러 로드
require_once __DIR__ . '/../config/db.php'; 

// 1. 카카오 REST API 키 설정
define('KAKAO_API_KEY', '444ad10cc767c97fe01cced6a23f90d4'); // 발급받으신 카카오 REST API 키를 입력하세요.

/**
 * 카카오 로컬 API를 활용하여 검색 키워드 기반의 정확한 도로명/지번 주소를 추출하는 함수
 */
function getFullAddress($regionContext, $keyword) {
    
    $api_key = '444ad10cc767c97fe01cced6a23f90d4'; 

   // 1차 검색: 키워드 단독 검색을 진행하여 카카오 시스템에서 가장 인지도 높은 장소를 우선 매칭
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
    
    // 2차 검색(Fallback): 1차 결과가 없을 경우 유저의 거주 지역 컨텍스트를 접두사로 결합하여 재검색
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

try {
    // CUSTOMER 테이블과 ITEM 테이블을 JOIN하여 거주지역과 거래장소를 한 번에 획득
    $select_sql = "SELECT TRIM(i.CNO) AS SELLER_CNO, i.ITEMNO, TRIM(c.REGION) AS SELLER_REGION, TRIM(i.TRADEPLACE) AS TRADEPLACE
                   FROM TP202402646.ITEM i
                   INNER JOIN TP202402646.CUSTOMER c ON TRIM(i.CNO) = TRIM(c.CNO)
                   WHERE i.TRADEPLACE IS NOT NULL";
                   
    $stmt = $conn->prepare($select_sql);
    $stmt->execute();
    $items = $stmt->fetchAll();

    echo "🔄 총 " . count($items) . "개의 매물 장소를 기반으로 카카오 API 주소 정제를 시작합니다.<br><br>";

    // 데이터 업데이트 트랜잭션 개시
    $conn->beginTransaction();

    foreach ($items as $item) {
        $cno = $item['SELLER_CNO'];
        $itemno = $item['ITEMNO'];
        $region = ($item['SELLER_REGION'] && $item['SELLER_REGION'] !== '지정 안 됨') ? $item['SELLER_REGION'] : '';
        $tradeplace = $item['TRADEPLACE'];

        // 카카오 API 연동 주소 변환 수행 
        $fullAddress = getFullAddress($region, $tradeplace);

        if ($fullAddress) {
            // 획득한 완전한 도로명 주소로 ITEM 테이블의 TRADEPLACE 업데이트
            $update_sql = "UPDATE TP202402646.ITEM 
                           SET TRADEPLACE = :full_address 
                           WHERE TRIM(CNO) = :cno AND ITEMNO = :itemno";
                           
            $up_stmt = $conn->prepare($update_sql);
            $up_stmt->execute([
                ':full_address' => $fullAddress,
                ':cno'          => $cno,
                ':itemno'       => $itemno
            ]);

            echo "✅ 변환 성공: [ID:{$cno} - No:{$itemno}] {$region} ({$tradeplace}) -> <b>{$fullAddress}</b><br>";
        } else {
            echo "❌ 변환 실패 (결과 없음): [ID:{$cno}] {$region} ({$tradeplace})<br>";
        }
    }

    // 커밋 확정
    $conn->commit();
    echo "<br>✨ 모든 데이터 정제 및 오라클 DB 반영이 완료되었습니다.";

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    die("<br>🚨 주소 변환 트랜잭션 실패: " . $e->getMessage());
}
?>