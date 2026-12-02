<?php
/**
 * Test suite kiểm tra validation chức năng đề xuất và chỉnh sửa đề tài:
 * 1. Bắt buộc nhập mô tả đề tài.
 * 2. Không chấp nhận mô tả rỗng hoặc chỉ chứa khoảng trắng.
 * 3. Hiển thị thông báo: "Vui lòng nhập mô tả đề tài."
 * 4. Kiểm tra sự phù hợp giữa loại đề tài và đợt thực tập/đồ án được chọn.
 * 5. Áp dụng thống nhất cho cả create và edit.
 * 6. Kiểm tra giao diện create.php và edit.php (dấu sao đỏ, feedback, attribute required).
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Models/Topic.php';
require_once __DIR__ . '/../app/Models/InternshipPeriod.php';
require_once __DIR__ . '/../app/Models/User.php';

use App\Core\Database;
use App\Models\Topic;
use App\Models\InternshipPeriod;

$pdo = Database::getConnection();
$passed = 0;
$failed = 0;

function assertTest(string $desc, bool $condition): void {
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$desc}\n";
        $passed++;
    } else {
        echo "[FAIL] {$desc}\n";
        $failed++;
    }
}

echo "=== KIỂM THỬ VALIDATION ĐỀ TÀI (BACKEND & UI) ===\n\n";

$pdo->beginTransaction();

try {
    // Tạo 2 đợt: 1 thực tập, 1 đồ án
    $periodInternshipId = InternshipPeriod::create([
        'code'        => 'DOT-TT-TEST-VAL',
        'name'        => 'Đợt Thực tập tốt nghiệp 2026',
        'type'        => InternshipPeriod::TYPE_INTERNSHIP,
        'start_date'  => '2026-10-01',
        'end_date'    => '2026-12-31',
        'status'      => InternshipPeriod::STATUS_ACTIVE,
        'description' => 'Mô tả đợt thực tập test',
    ]);

    $periodGradId = InternshipPeriod::create([
        'code'        => 'DOT-DA-TEST-VAL',
        'name'        => 'Đợt Đồ án tốt nghiệp 2026',
        'type'        => InternshipPeriod::TYPE_GRADUATION_PROJECT,
        'start_date'  => '2026-10-01',
        'end_date'    => '2026-12-31',
        'status'      => InternshipPeriod::STATUS_ACTIVE,
        'description' => 'Mô tả đợt đồ án test',
    ]);

    // Tạo 1 user giảng viên test
    $stmtUser = $pdo->prepare("INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `status`) VALUES ('gv_val_test', 'gv_val@vinhuni.edu.vn', 'hash_val', 'GV Kiểm Thử', 1)");
    $stmtUser->execute();
    $testUserId = (int)$pdo->lastInsertId();

    // 1. Kiểm tra validation mô tả để trống
    $errors1 = Topic::validate([
        'code'        => 'VAL-DT-01',
        'name'        => 'Tên đề tài kiểm thử mô tả trống',
        'description' => '',
        'type'        => Topic::TYPE_INTERNSHIP,
        'period_id'   => $periodInternshipId,
        'proposer_id' => $testUserId,
    ]);
    assertTest('Topic::validate trả về lỗi khi mô tả để trống', isset($errors1['description']));
    assertTest('Nội dung lỗi mô tả để trống chính xác là "Vui lòng nhập mô tả đề tài."', ($errors1['description'] ?? '') === 'Vui lòng nhập mô tả đề tài.');

    // 2. Kiểm tra validation mô tả chỉ chứa khoảng trắng
    $errors2 = Topic::validate([
        'code'        => 'VAL-DT-02',
        'name'        => 'Tên đề tài kiểm thử mô tả khoảng trắng',
        'description' => "   \t \n \r  ",
        'type'        => Topic::TYPE_INTERNSHIP,
        'period_id'   => $periodInternshipId,
        'proposer_id' => $testUserId,
    ]);
    assertTest('Topic::validate trả về lỗi khi mô tả chỉ chứa khoảng trắng', isset($errors2['description']));
    assertTest('Nội dung lỗi mô tả khoảng trắng chính xác là "Vui lòng nhập mô tả đề tài."', ($errors2['description'] ?? '') === 'Vui lòng nhập mô tả đề tài.');

    // 3. Kiểm tra kiểm tra sự phù hợp giữa loại đề tài và đợt: Đề tài Thực tập nhưng chọn đợt Đồ án
    $errors3 = Topic::validate([
        'code'        => 'VAL-DT-03',
        'name'        => 'Đề tài thực tập chọn nhầm đợt đồ án',
        'description' => 'Mô tả chi tiết hợp lệ cho đề tài',
        'type'        => Topic::TYPE_INTERNSHIP,
        'period_id'   => $periodGradId,
        'proposer_id' => $testUserId,
    ]);
    assertTest('Topic::validate trả về lỗi period_id khi đề tài Thực tập chọn đợt Đồ án', isset($errors3['period_id']));
    assertTest('Thông báo lỗi chỉ rõ sự không phù hợp giữa loại đề tài và loại đợt', str_contains($errors3['period_id'] ?? '', 'không phù hợp với loại của đợt được chọn'));

    // 4. Kiểm tra kiểm tra sự phù hợp giữa loại đề tài và đợt: Đề tài Đồ án nhưng chọn đợt Thực tập
    $errors4 = Topic::validate([
        'code'        => 'VAL-DT-04',
        'name'        => 'Đề tài đồ án chọn nhầm đợt thực tập',
        'description' => 'Mô tả chi tiết hợp lệ cho đề tài',
        'type'        => Topic::TYPE_GRADUATION_PROJECT,
        'period_id'   => $periodInternshipId,
        'proposer_id' => $testUserId,
    ]);
    assertTest('Topic::validate trả về lỗi period_id khi đề tài Đồ án chọn đợt Thực tập', isset($errors4['period_id']));
    assertTest('Thông báo lỗi chỉ rõ sự không phù hợp giữa loại đề tài và loại đợt (ngược lại)', str_contains($errors4['period_id'] ?? '', 'không phù hợp với loại của đợt được chọn'));

    // 5. Kiểm thử Topic::create không lưu vào DB khi mô tả không hợp lệ
    $createDescFailed = false;
    try {
        Topic::create([
            'code'        => 'VAL-FAIL-01',
            'name'        => 'Đề tài lỗi không lưu',
            'description' => '   ',
            'type'        => Topic::TYPE_INTERNSHIP,
            'period_id'   => $periodInternshipId,
            'proposer_id' => $testUserId,
        ]);
    } catch (InvalidArgumentException $e) {
        $createDescFailed = ($e->getMessage() === 'Vui lòng nhập mô tả đề tài.');
    }
    assertTest('Topic::create ném InvalidArgumentException và không lưu khi mô tả rỗng/khoảng trắng', $createDescFailed);
    assertTest('Xác nhận đề tài VAL-FAIL-01 không tồn tại trong database', Topic::findByCode('VAL-FAIL-01') === null);

    // 6. Kiểm thử Topic::create không lưu vào DB khi loại đề tài không khớp loại đợt
    $createPeriodMismatchFailed = false;
    try {
        Topic::create([
            'code'        => 'VAL-FAIL-02',
            'name'        => 'Đề tài lỗi lệch đợt không lưu',
            'description' => 'Mô tả hợp lệ',
            'type'        => Topic::TYPE_GRADUATION_PROJECT,
            'period_id'   => $periodInternshipId,
            'proposer_id' => $testUserId,
        ]);
    } catch (InvalidArgumentException $e) {
        $createPeriodMismatchFailed = str_contains($e->getMessage(), 'không phù hợp với loại của đợt được chọn');
    }
    assertTest('Topic::create ném InvalidArgumentException và không lưu khi loại đề tài lệch đợt', $createPeriodMismatchFailed);
    assertTest('Xác nhận đề tài VAL-FAIL-02 không tồn tại trong database', Topic::findByCode('VAL-FAIL-02') === null);

    // 7. Tạo một đề tài hợp lệ
    $validTopicId = Topic::create([
        'code'        => 'VAL-OK-01',
        'name'        => 'Đề tài hợp lệ hoàn toàn',
        'description' => 'Mô tả chi tiết và đầy đủ cho đề tài hợp lệ',
        'type'        => Topic::TYPE_INTERNSHIP,
        'period_id'   => $periodInternshipId,
        'proposer_id' => $testUserId,
    ]);
    assertTest('Topic::create thành công khi dữ liệu mô tả và loại đợt đều hợp lệ', $validTopicId > 0);

    // 8. Chỉnh sửa (Topic::update) với mô tả rỗng hoặc toàn khoảng trắng bị từ chối
    $updateDescFailed = false;
    try {
        Topic::update($validTopicId, [
            'description' => "  \n  ",
        ]);
    } catch (InvalidArgumentException $e) {
        $updateDescFailed = ($e->getMessage() === 'Vui lòng nhập mô tả đề tài.');
    }
    assertTest('Topic::update ném ngoại lệ khi cập nhật mô tả rỗng/khoảng trắng', $updateDescFailed);

    $topicAfterFailedUpdate = Topic::findById($validTopicId);
    assertTest('Mô tả cũ trong database được bảo toàn nguyên vẹn sau khi update lỗi', $topicAfterFailedUpdate['description'] === 'Mô tả chi tiết và đầy đủ cho đề tài hợp lệ');

    // 9. Chỉnh sửa (Topic::update) đổi sang đợt không khớp loại bị từ chối
    $updatePeriodMismatchFailed = false;
    try {
        Topic::update($validTopicId, [
            'period_id' => $periodGradId, // đổi sang đợt đồ án trong khi type là internship
        ]);
    } catch (InvalidArgumentException $e) {
        $updatePeriodMismatchFailed = str_contains($e->getMessage(), 'không phù hợp với loại của đợt được chọn');
    }
    assertTest('Topic::update từ chối khi cập nhật đợt không phù hợp với loại đề tài', $updatePeriodMismatchFailed);

    // 10. Chỉnh sửa (Topic::update) thành công với mô tả mới hợp lệ
    $updateSuccess = Topic::update($validTopicId, [
        'description' => 'Mô tả mới đã được cập nhật thành công và hoàn toàn hợp lệ',
    ]);
    $topicAfterSuccessUpdate = Topic::findById($validTopicId);
    assertTest('Topic::update thành công khi cập nhật mô tả hợp lệ', $updateSuccess && $topicAfterSuccessUpdate['description'] === 'Mô tả mới đã được cập nhật thành công và hoàn toàn hợp lệ');

} finally {
    $pdo->rollBack();
}

// 11. Kiểm tra mã nguồn View: create.php và edit.php
echo "\n--- Kiểm tra mã nguồn View create.php và edit.php ---\n";

$createView = file_get_contents(__DIR__ . '/../app/Views/topics/create.php');
$editView   = file_get_contents(__DIR__ . '/../app/Views/topics/edit.php');

assertTest('create.php: Nhãn Mô tả có class "form-label required"', str_contains($createView, '<label class="form-label required" for="description">Mô tả</label>'));
assertTest('create.php: Textarea mô tả có thuộc tính required', str_contains($createView, 'id="description"') && str_contains($createView, 'name="description"') && str_contains($createView, 'required'));
assertTest('create.php: Option đợt có thuộc tính data-type', str_contains($createView, 'data-type='));
assertTest('create.php: Có JavaScript kiểm tra mô tả không rỗng / khoảng trắng', str_contains($createView, 'descTextarea.value.trim()') && str_contains($createView, 'Vui lòng nhập mô tả đề tài.'));
assertTest('create.php: Có JavaScript kiểm tra tính phù hợp giữa loại đề tài và đợt', str_contains($createView, 'checkPeriodType') && str_contains($createView, 'không phù hợp với loại của đợt được chọn'));

assertTest('edit.php: Nhãn Mô tả có class "form-label required"', str_contains($editView, '<label class="form-label required" for="description">Mô tả</label>'));
assertTest('edit.php: Textarea mô tả có thuộc tính required', str_contains($editView, 'id="description"') && str_contains($editView, 'name="description"') && str_contains($editView, 'required'));
assertTest('edit.php: Option đợt có thuộc tính data-type', str_contains($editView, 'data-type='));
assertTest('edit.php: Có JavaScript kiểm tra mô tả không rỗng / khoảng trắng', str_contains($editView, 'descTextarea.value.trim()') && str_contains($editView, 'Vui lòng nhập mô tả đề tài.'));
assertTest('edit.php: Có JavaScript kiểm tra tính phù hợp giữa loại đề tài và đợt', str_contains($editView, 'checkPeriodType') && str_contains($editView, 'không phù hợp với loại của đợt được chọn'));

echo "\nTổng kết: {$passed} passed, {$failed} failed.\n";
if ($failed > 0) {
    exit(1);
}
