<?php
// my-carrot-market/views/search.php 전체 코드

require_once '../config/db.php';

// 🎯 [추가] 검색어 변환을 위한 카카오 로컬 API 주소 추출 함수 정의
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

// 세션 시작 체크 (거주지역 컨텍스트 조회를 위함)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 다중 조건 검색 파라미터 수집 (기본 3개 행 입력 구조)
$fields    = isset($_GET['field']) ? $_GET['field'] : ['title', 'description', 'tradeplace'];
$keywords  = isset($_GET['keyword']) ? $_GET['keyword'] : ['', '', ''];
$operators = isset($_GET['operator']) ? $_GET['operator'] : ['AND', 'AND', 'AND'];

// 카테고리 및 가격 범위 추가 
$keyword_category = isset($_GET['keyword_category']) ? trim($_GET['keyword_category']) : '';
$min_price = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? intval($_GET['min_price']) : null;
$max_price = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? intval($_GET['max_price']) : null;

// 정렬 기준 파라미터 수집 (기본값: 날짜 / 내림차순)
$sort_target = isset($_GET['sort_target']) ? trim($_GET['sort_target']) : 'date';
$sort_direction = isset($_GET['sort_direction']) ? strtoupper(trim($_GET['sort_direction'])) : 'DESC';

if (!in_array($sort_direction, ['ASC', 'DESC'])) {
    $sort_direction = 'DESC';
}

try {
    // 기본 검색 쿼리 작성 (거래 완료 및 판매 완료 항목은 기본 제외)
    $sql = "SELECT TRIM(i.CNO) AS ITEM_SELLER_CNO, i.ITEMNO, i.TITLE, i.DESCRIPTION, i.CATEGORY, i.PRICE, i.TRADEPLACE, i.SELLSTATUS,
                   TO_CHAR(i.REGDATETIME, 'YYYY-MM-DD') AS REGDATE_TEXT, c.NICKNAME AS SELLER_NICKNAME
            FROM TP202402646.ITEM i
            LEFT JOIN TP202402646.CUSTOMER c ON TRIM(i.CNO) = TRIM(c.CNO)
            WHERE i.SELLSTATUS NOT IN ('거래 완료', '판매 완료')";
    
    $params = []; 
    $sub_conditions = [];

    // 사용자가 입력한 동적 다중 필드 조건문 빌드 (대소문자 구분 없이 처리)
    for ($i = 0; $i < count($fields); $i++) {
        $field = trim($fields[$i]);
        $keyword = trim($keywords[$i]);
        $op = isset($operators[$i]) ? trim($operators[$i]) : 'AND';

        if ($keyword === '') continue; // 키워드가 비어있는 행은 패스

        //대소문자 무관 검색을 위해 UPPER 적용
        $column = '';
        if ($field === 'title') $column = 'UPPER(i.TITLE)';
        elseif ($field === 'description') $column = 'UPPER(i.DESCRIPTION)';
        elseif ($field === 'tradeplace') $column = 'UPPER(i.TRADEPLACE)';
        elseif ($field === 'nickname') $column = 'UPPER(c.NICKNAME)';
        else continue;

        // 🎯 [변경] 거래희망장소(tradeplace)인 경우에만 카카오 주소 매핑 조건 분기 수립
        if ($field === 'tradeplace') {
            $search_context = '';
            if (isset($_SESSION['user_cno'])) {
                try {
                    $user_stmt = $conn->prepare("SELECT REGION FROM TP202402646.CUSTOMER WHERE TRIM(CNO) = :cno");
                    $user_stmt->execute([':cno' => trim($_SESSION['user_cno'])]);
                    $user_reg = $user_stmt->fetchColumn();
                    if ($user_reg && $user_reg !== '지정 안 됨') {
                        $search_context = trim($user_reg);
                    }
                } catch (Exception $ex) {}
            }

            $mappedAddress = getFullAddress($search_context, $keyword);

            if ($mappedAddress) {
                // 기존 입력 검색어("충남대")와 카카오 매핑 도로명 주소("대학로 99") 모두 대응할 수 있도록 처리
                $param_name_orig = ":keyword_orig_" . $i;
                $param_name_mapped = ":keyword_mapped_" . $i;

                if ($op === 'NOT') {
                    $clause = "({$column} NOT LIKE {$param_name_orig} AND {$column} NOT LIKE {$param_name_mapped})";
                    $join_op = 'AND';
                } else {
                    $clause = "({$column} LIKE {$param_name_orig} OR {$column} LIKE {$param_name_mapped})";
                    $join_op = $op;
                }

                $params[$param_name_orig] = '%' . strtoupper($keyword) . '%';
                $params[$param_name_mapped] = '%' . strtoupper($mappedAddress) . '%';
            } else {
                $param_name = ":keyword_" . $i;
                if ($op === 'NOT') {
                    $clause = "{$column} NOT LIKE {$param_name}";
                    $join_op = 'AND';
                } else {
                    $clause = "{$column} LIKE {$param_name}";
                    $join_op = $op;
                }
                $params[$param_name] = '%' . strtoupper($keyword) . '%';
            }
        } else {
            // 거래희망장소가 아닌 일반 필드는 기존 통합 처리
            $param_name = ":keyword_" . $i;
            if ($op === 'NOT') {
                $clause = "{$column} NOT LIKE {$param_name}";
                $join_op = 'AND';
            } else {
                $clause = "{$column} LIKE {$param_name}";
                $join_op = $op;
            }
            $params[$param_name] = '%' . strtoupper($keyword) . '%';
        }
        
        $sub_conditions[] = [
            'sql' => $clause,
            'op'  => $join_op
        ];
    }

    // 동적 생성된 Where 서브 조건문 결합
    if (!empty($sub_conditions)) {
        $compiled_where = "";
        foreach ($sub_conditions as $index => $cond) {
            if ($index === 0) {
                $compiled_where .= "(" . $cond['sql'];
            } else {
                $prev_op = $sub_conditions[$index - 1]['op'];
                $compiled_where .= " " . $prev_op . " " . $cond['sql'];
            }
        }
        $compiled_where .= ")";
        $sql .= " AND " . $compiled_where;
    }

    // 카테고리 필터 
    if ($keyword_category !== '' && $keyword_category !== '전체') {
        $sql .= " AND TRIM(i.CATEGORY) = :keyword_category";
        $params[':keyword_category'] = $keyword_category;
    }

    // 가격 범위 필터
    if ($min_price !== null) {
        $sql .= " AND i.PRICE >= :min_price";
        $params[':min_price'] = $min_price;
    }
    if ($max_price !== null) {
        $sql .= " AND i.PRICE <= :max_price";
        $params[':max_price'] = $max_price;
    }

    // 정렬 기준 설정
    switch ($sort_target) {
        case 'title':
            $sql .= " ORDER BY i.TITLE " . $sort_direction . ", i.REGDATETIME DESC";
            break;
        case 'price':
            $sql .= " ORDER BY i.PRICE " . $sort_direction . ", i.REGDATETIME DESC";
            break;
        case 'date':
        default:
            $sql .= " ORDER BY i.REGDATETIME " . $sort_direction;
            break;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

} catch (PDOException $e) {
    die("검색 처리 중 오류가 발생했습니다: " . $e->getMessage());
}

include_once '../includes/header.php';
?>

<style>
   
    .riss-detail-box { background-color: #f4f6fa; border: 1px solid #dce1eb; border-radius: 12px; padding: 35px; margin-bottom: 25px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
    .riss-title-banner { font-size: 28px; font-weight: bold; text-align: center; color: #212529; margin-bottom: 8px; letter-spacing: -0.5px; }
    .riss-sub-banner { text-align: center; color: #666; font-size: 14px; margin-bottom: 30px; }
    
    
    .riss-search-row { display: flex; align-items: center; gap: 10px; margin-bottom: 15px; width: 100%; }
    .field-select { width: 140px; padding: 11px; border: 1px solid #b0b8c4; border-radius: 6px; font-size: 14px; background: #fff; height: 44px; cursor: pointer; outline: none; font-weight: 500; color: #495057; }
    .riss-input { flex: 1; padding: 11px 16px; border: 1px solid #b0b8c4; border-radius: 6px; font-size: 14px; height: 44px; outline: none; background: #fff; box-sizing: border-box; }
    .riss-input:focus, .field-select:focus { border-color: #FF7E36; box-shadow: 0 0 0 3px rgba(255, 126, 54, 0.1); }
    
    
    .riss-op-select { width: 100px; padding: 11px; border: 1px solid #ff7e36; background-color: #FF7E36; color: #fff; font-weight: bold; border-radius: 6px; font-size: 14px; height: 44px; cursor: pointer; text-align: center; outline: none; appearance: none; -webkit-appearance: none; }
    .riss-op-select option { background: #fff; color: #333; font-weight: normal; }

    .advanced-filter-row { display: flex; gap: 15px; margin-top: 20px; padding-top: 20px; border-top: 1px dashed #ccd1d7; flex-wrap: wrap; }
    .adv-group { flex: 1; min-width: 200px; display: flex; align-items: center; gap: 10px; }
    .adv-label { font-size: 14px; font-weight: bold; color: #495057; min-width: 70px; text-align: right; }
    
    .sort-row { justify-content: flex-end; width: 100%; border-top: 1px solid #e9ecef; padding-top: 15px; margin-top: 15px; }
    .sort-select-box { display: flex; gap: 8px; align-items: center; }
    .sort-target-select { width: 130px; border: 1px solid #ff7e36; color: #ff7e36; font-weight: bold; height: 38px; border-radius: 4px; padding: 5px; }
    .sort-dir-select { width: 110px; border: 1px solid #495057; color: #495057; font-weight: bold; height: 38px; border-radius: 4px; padding: 5px; }

    .action-btn-zone { display: flex; justify-content: center; gap: 12px; margin-top: 30px; }
    .btn-riss-submit { background-color: #FF7E36; color: #fff; border: none; padding: 13px 45px; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; transition: background 0.15s; box-shadow: 0 2px 5px rgba(255,126,54,0.2); }
    .btn-riss-submit:hover { background-color: #e66f2e; }
    .btn-riss-reset { background-color: #495057; color: #fff; border: none; padding: 13px 45px; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; text-decoration: none; text-align: center; display: inline-block; }
    .btn-riss-reset:hover { background-color: #343a40; }

    .item-grid { display: grid !important; grid-template-columns: repeat(4, 1fr) !important; gap: 30px 20px !important; align-items: start !important; margin-top: 25px; }
    .item-card-link { display: block !important; text-decoration: none !important; color: inherit !important; }
    .item-card { display: flex !important; flex-direction: column !important; background-color: #ffffff !important; border-radius: 12px !important; overflow: hidden !important; height: 340px !important; border: 1px solid #e9ecef !important; box-shadow: 0 2px 8px rgba(0,0,0,0.03) !important; box-sizing: border-box !important; }
    .item-thumbnail { width: 100% !important; height: 220px !important; background-color: #f8f9fa !important; display: flex !important; align-items: center !important; justify-content: center !important; overflow: hidden !important; border-bottom: 1px solid #f1f3f5 !important; }
    .item-thumbnail img { width: 100% !important; height: 100% !important; object-fit: contain !important; }
    .item-info { padding: 12px !important; height: 120px !important; display: flex !important; flex-direction: column !important; }
    .item-title { font-size: 15px !important; font-weight: 500 !important; color: #212529 !important; line-height: 1.4 !important; margin: 0 0 4px 0 !important; white-space: nowrap !important; overflow: hidden !important; text-overflow: ellipsis !important; }
    .item-meta { font-size: 13px !important; color: #868e96 !important; margin-bottom: auto !important; }
    .item-price { font-size: 16px !important; font-weight: bold !important; color: #ff7e36 !important; }

    @media (max-width: 768px) {
        .riss-search-row { flex-direction: column; align-items: stretch; gap: 5px; }
        .field-select, .riss-op-select { width: 100%; }
        .advanced-filter-row { flex-direction: column; }
        .item-grid { grid-template-columns: repeat(2, 1fr) !important; }
    }
</style>

<div class="main-container" style="max-width: 1024px; margin: 0 auto; padding: 20px;">
    
    <div class="riss-detail-box">
        <div class="riss-title-banner">상세 다중 검색 시스템</div>
        <div class="riss-sub-banner">어떤 자료를 찾고 계신가요? 조건 조합을 선택하여 좀 더 상세하게 제한합니다.</div>
        
        <form id="searchForm" action="search.php" method="GET">
            
            <?php for($row_idx = 0; $row_idx < 3; $row_idx++): ?>
                <div class="riss-search-row">
                    <select name="field[]" class="field-select">
                        <option value="title" <?php echo ($fields[$row_idx] === 'title') ? 'selected' : ''; ?>>물품명</option>
                        <option value="description" <?php echo ($fields[$row_idx] === 'description') ? 'selected' : ''; ?>>상세설명</option>
                        <option value="tradeplace" <?php echo ($fields[$row_idx] === 'tradeplace') ? 'selected' : ''; ?>>거래희망장소</option>
                        <option value="nickname" <?php echo ($fields[$row_idx] === 'nickname') ? 'selected' : ''; ?>>판매자 닉네임</option>
                    </select>

                    <input type="text" name="keyword[]" class="riss-input" placeholder="검색어를 입력해 주세요." value="<?php echo htmlspecialchars($keywords[$row_idx]); ?>">
                    
                    <select name="operator[]" class="riss-op-select">
                        <option value="AND" <?php echo (isset($operators[$row_idx]) && $operators[$row_idx] === 'AND') ? 'selected' : ''; ?>>AND ▾</option>
                        <option value="OR" <?php echo (isset($operators[$row_idx]) && $operators[$row_idx] === 'OR') ? 'selected' : ''; ?>>OR ▾</option>
                        <option value="NOT" <?php echo (isset($operators[$row_idx]) && $operators[$row_idx] === 'NOT') ? 'selected' : ''; ?>>NOT ▾</option>
                    </select>
                </div>
            <?php endfor; ?>

            <div class="advanced-filter-row">
                <div class="adv-group">
                    <span class="adv-label">카테고리</span>
                    <select name="keyword_category" class="field-select" style="width: 100%;">
                        <option value="전체" <?php echo ($keyword_category === '전체' || empty($keyword_category)) ? 'selected' : ''; ?>>전체 카테고리</option>
                        <?php 
                        $categories = ['디지털기기', '캠핑/레저', '도서', '가구/인테리어', '패션잡화', '주방용품', '생활가전', '유아용품', '반려동물용품', '스포츠'];
                        foreach($categories as $cat) {
                            $selected = ($keyword_category === $cat) ? 'selected' : '';
                            echo "<option value='$cat' $selected>$cat</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="adv-group" style="flex: 1.5;">
                    <span class="adv-label">가격 범위</span>
                    <input type="number" name="min_price" class="riss-input" placeholder="최소 가격" min="0" value="<?php echo ($min_price !== null) ? $min_price : ''; ?>" style="height:44px;">
                    <span style="color: #868e96;">~</span>
                    <input type="number" name="max_price" class="riss-input" placeholder="최대 가격" min="0" value="<?php echo ($max_price !== null) ? $max_price : ''; ?>" style="height:44px;">
                </div>
            </div>

            <div class="riss-search-row sort-row">
                <div class="adv-label" style="width: auto; padding-right: 5px;">결과 정렬 기준</div>
                <div class="sort-select-box">
                    <select name="sort_target" class="sort-target-select" onchange="document.getElementById('searchForm').submit();">
                        <option value="date" <?php echo ($sort_target === 'date') ? 'selected' : ''; ?>>날짜 순</option>
                        <option value="title" <?php echo ($sort_target === 'title') ? 'selected' : ''; ?>>제목 순</option>
                        <option value="price" <?php echo ($sort_target === 'price') ? 'selected' : ''; ?>>가격 순</option>
                    </select>

                    <select name="sort_direction" class="sort-dir-select" onchange="document.getElementById('searchForm').submit();">
                        <option value="ASC" <?php echo ($sort_direction === 'ASC') ? 'selected' : ''; ?>>🔼 오름차순</option>
                        <option value="DESC" <?php echo ($sort_direction === 'DESC') ? 'selected' : ''; ?>>🔽 내림차순</option>
                    </select>
                </div>
            </div>

            <div class="action-btn-zone">
                <button type="submit" class="btn-riss-submit">🔍 다중 필터 검색하기</button>
                <a href="search.php" class="btn-riss-reset">🔄 조건 초기화</a>
            </div>
        </form>
    </div>

    <section class="item-section">
        <?php if (empty($items)): ?>
            <div style="text-align:center; background:#fff; padding:60px 20px; border:1px solid #e9ecef; border-radius:12px;">
                <p style="color:#868e96; margin:0; font-size:15px;">설정하신 조건 연산식 조합과 매칭되는 중고 매물이 존재하지 않습니다.</p>
            </div>
        <?php else: ?>
            <div class="item-grid">
                <?php foreach ($items as $item): ?>
                    <a href="item_detail.php?cno=<?php echo urlencode($item['ITEM_SELLER_CNO']); ?>&itemno=<?php echo urlencode($item['ITEMNO']); ?>" class="item-card-link">
                        <article class="item-card">
                            <div class="item-thumbnail">
                                <img src="get_image.php?cno=<?php echo urlencode(trim($item['ITEM_SELLER_CNO'])); ?>&itemno=<?php echo $item['ITEMNO']; ?>&pic=1" alt="상품 이미지">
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
                                    <span style="margin:0 2px;">•</span>
                                    <span class="item-date"><?php echo htmlspecialchars($item['REGDATE_TEXT']); ?></span>
                                </div>
                                <div class="item-price"><?php echo number_format($item['PRICE']); ?>원</div>
                            </div>
                        </article>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php include_once '../includes/footer.php'; ?>