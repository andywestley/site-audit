<?php
// public/admin/tabs/users.php
?>
<div class="tab-pane fade" id="users" role="tabpanel">
    <div class="row">
        <div class="col-md-6">
            <h5>Existing Users</h5>
            <table class="table table-sm">
                <thead><tr><th>Username</th><th>Created</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['username']) ?> 
                            <?php if($u['username'] === ($_SESSION['username'] ?? '')) echo '<span class="badge bg-info">You</span>'; ?>
                        </td>
                        <td><span class="utc-time" data-format="date" data-utc="<?= htmlspecialchars($u['created_at']) ?>"><?= substr($u['created_at'], 0, 10) ?></span></td>
                        <td>
                            <?php if($u['username'] !== ($_SESSION['username'] ?? '')): ?>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Delete user <?= $u['username'] ?>?');">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="username" value="<?= htmlspecialchars($u['username']) ?>">
                                <button class="btn btn-danger btn-sm py-0">Del</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="col-md-6 border-start">
            <h5>Create New User</h5>
            <form method="post" class="mb-4">
                <input type="hidden" name="action" value="create_user">
                <div class="mb-2">
                    <input type="text" name="new_username" class="form-control form-control-sm" placeholder="Username" required>
                </div>
                <div class="mb-2">
                    <input type="password" name="new_password" class="form-control form-control-sm" placeholder="Password" required>
                </div>
                <button class="btn btn-success btn-sm w-100">Create User</button>
            </form>
            
            <hr>
            
            <h5>Change Your Password</h5>
            <form method="post">
                <input type="hidden" name="action" value="change_password">
                <div class="mb-2">
                    <input type="password" name="new_password" class="form-control form-control-sm" placeholder="New Password" autocomplete="new-password">
                </div>
                <div class="mb-2">
                    <input type="password" name="confirm_password" class="form-control form-control-sm" placeholder="Confirm" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm w-100">Update My Password</button>
            </form>
        </div>
    </div>
</div>
