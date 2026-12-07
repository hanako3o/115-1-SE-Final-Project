<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>志願排課系統</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>志願排課模組 — 我的排課清單</h2>
        <div>
            <a href="<?= site_url('/') ?>" class="btn btn-outline-secondary btn-sm">回首頁</a>
        </div>
    </div>

    <?php if (session()->getFlashdata('message')): ?>
        <div class="alert alert-success"><?= esc(session()->getFlashdata('message')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <!-- 新增志願排課表單 -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-primary text-white">登記志願排課時段</div>
        <div class="card-body">
            <form action="<?= site_url('schedules/create') ?>" method="post" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-3">
                    <label class="form-label">課程名稱</label>
                    <input type="text" name="course_name" class="form-control" placeholder="例如：軟體工程" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">希望教室編號 (room_id)</label>
                    <input type="number" name="room_id" class="form-control" placeholder="例如：101" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">排課日期</label>
                    <input type="date" name="schedule_date" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">開始時間</label>
                    <input type="time" name="start_time" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">結束時間</label>
                    <input type="time" name="end_time" class="form-control" required>
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary">新增志願排課</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 我的課程清單（支援直接修改與刪除） -->
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">已登記課程清單</div>
        <div class="card-body table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-secondary">
                    <tr>
                        <th>課程名稱</th>
                        <th>教室 ID</th>
                        <th>日期</th>
                        <th>開始時間</th>
                        <th>結束時間</th>
                        <th>狀態</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="7" class="text-center text-muted">目前尚無排課資料</td></tr>
                    <?php else: ?>
                        <?php foreach ($schedules as $row): ?>
                            <tr>
                                <form action="<?= site_url('schedules/update/' . $row['id']) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <td><input type="text" name="course_name" value="<?= esc($row['course_name']) ?>" class="form-control form-control-sm" required></td>
                                    <td><input type="number" name="room_id" value="<?= esc($row['room_id']) ?>" class="form-control form-control-sm" style="width: 80px;" required></td>
                                    <td><input type="date" name="schedule_date" value="<?= esc($row['schedule_date']) ?>" class="form-control form-control-sm" required></td>
                                    <td><input type="time" name="start_time" value="<?= esc($row['start_time']) ?>" class="form-control form-control-sm" required></td>
                                    <td><input type="time" name="end_time" value="<?= esc($row['end_time']) ?>" class="form-control form-control-sm" required></td>
                                    <td><span class="badge bg-info text-dark"><?= esc($row['status']) ?></span></td>
                                    <td class="d-flex gap-1">
                                        <button type="submit" class="btn btn-success btn-sm">儲存修改</button>
                                </form>
                                        <form action="<?= site_url('schedules/delete/' . $row['id']) ?>" method="post" onsubmit="return confirm('確定要刪除此排課嗎？');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-danger btn-sm">刪除</button>
                                        </form>
                                    </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>