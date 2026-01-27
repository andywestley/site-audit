<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Blocked Form Test</title>
</head>
<body>
    <h1>Blocked Registration Form</h1>
    <form id="regForm" novalidate>
        <div>
            <label for="username">Username (Required)</label>
            <input type="text" id="username" name="username" required>
            <!-- Error message not associated -->
            <span id="username-error" style="color: red; display: none;">Username is required</span>
        </div>
        <button type="submit" id="submitBtn">Register</button>
    </form>

    <script>
        document.getElementById('regForm').addEventListener('submit', function(e) {
            e.preventDefault(); // Block submission
            const user = document.getElementById('username');
            const err = document.getElementById('username-error');
            
            if (!user.value) {
                // Show error visually only
                err.style.display = 'block';
                
                // Bad focus management: Focus moves to input but no ARIA
                user.focus(); 
                
                // OR: Focus stays on button (Validation Focus Fail)
                // document.getElementById('submitBtn').focus();
            }
        });
    </script>
</body>
</html>
