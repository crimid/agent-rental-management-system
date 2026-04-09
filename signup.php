<!DOCTYPE html>
<html>
<head>

<title>Register</title>

<link rel="stylesheet" href="public/css/style.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

</head>

<body>

<div class="container">

<div class="row justify-content-center align-items-center" style="height:100vh">

<div class="col-md-4">

<div class="login-card">

<h3 class="text-center mb-4">Create Account</h3>

<form action="register.php" method="POST">

<div class="mb-3">
<label>Username</label>
<input type="text" name="username" class="form-control" required>
</div>

<div class="mb-3">
<label>Password</label>
<input type="password" name="password" class="form-control" required>
</div>

<button class="btn btn-primary w-100">Register</button>

<p class="text-center mt-3">
Already have account?
<a href="login.php">Login</a>
</p>

</form>

</div>

</div>
</div>
</div>

</body>
</html>