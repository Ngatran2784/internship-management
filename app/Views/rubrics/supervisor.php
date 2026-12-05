<?php
$pageTitle = $pageHeading = 'Phiếu chấm hướng dẫn';
require dirname(__DIR__) . '/layouts/header.php';
?>
<div class="container-xl">
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= $escape($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success" role="status"><?= $escape($success) ?></div><?php endif; ?>
    <?php if (isset($assignment)): ?>
        <form class="card" method="post" action="<?= $escape($baseUrl . '/rubrics/supervisor') ?>">
            <input type="hidden" name="_csrf" value="<?= $escape($csrf) ?>">
            <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
            <input type="hidden" name="rubric_id" value="<?= (int)$rubric['id'] ?>">
            <div class="card-body">
                <h2 class="card-title"><?= $escape($rubric['name']) ?></h2>
                <p><?= $escape($assignment['student_name']) ?> · <?= $escape($assignment['topic_name']) ?></p>
                <?php foreach ($criteria as $criterion): $id = (int)$criterion['id']; ?>
                    <div class="mb-3">
                        <label class="form-label" for="score-<?= $id ?>">
                            <?= $escape($criterion['title']) ?> (<?= $escape($criterion['weight']) ?>%)
                        </label>
                        <?php if ($criterion['description']): ?>
                            <p class="text-secondary"><?= $escape($criterion['description']) ?></p>
                        <?php endif; ?>
                        <input class="form-control" id="score-<?= $id ?>" name="scores[<?= $id ?>]"
                               type="number" min="0" max="<?= $escape($criterion['max_score']) ?>" step="0.01"
                               value="<?= $escape($criterion['score'] ?? '') ?>" required <?= $editable ? '' : 'readonly' ?>>
                        <label class="form-label mt-2" for="comment-<?= $id ?>">Nhận xét tiêu chí</label>
                        <input class="form-control" id="comment-<?= $id ?>" name="criterion_comments[<?= $id ?>]"
                               maxlength="500" value="<?= $escape($criterion['comment'] ?? '') ?>" <?= $editable ? '' : 'readonly' ?>>
                    </div>
                <?php endforeach; ?>
                <label class="form-label" for="general-comment">Nhận xét chung</label>
                <textarea class="form-control" id="general-comment" name="general_comment" maxlength="5000"
                          <?= $editable ? '' : 'readonly' ?>><?= $escape($evaluation['general_comment'] ?? '') ?></textarea>
                <?php if ($evaluation): ?>
                    <p class="mt-3 mb-0">Tổng điểm <?= $escape($evaluation['total_score']) ?> / <?= $escape($rubric['max_score']) ?></p>
                <?php endif; ?>
            </div>
            <div class="card-footer">
                <?php if ($editable): ?>
                    <button class="btn btn-primary" type="submit">Lưu phiếu chấm</button>
                <?php else: ?>
                    <span class="text-secondary">Phiếu đã khóa hoặc đã công bố.</span>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layouts/footer.php'; ?>
