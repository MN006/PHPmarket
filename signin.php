<?php
    include "connect.php";
    if(isset($_POST["submit"])){
        $pass = $_POST["pass"];
        $email = $_POST["email"];

        $stmt = mysqli_prepare($conn, "SELECT id, email, password_hash, role FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if($user){

                if(password_verify($pass,$user["password_hash"])){
                    session_start();
                    $_SESSION["id"] = $user["id"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["loggedin"] = true;
                    $_SESSION['role'] = $user['role'];
                    
                    header("Location: dashboard.php");
                    exit;
                }
                else{
                    $msg = "Wrong Password";
                }

            }
            else{
                $msg = "User not found";
                }
        }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in</title>
    <link rel="stylesheet" href="css/output.css">
</head>

<body class="bg-white text-gray-900 antialiased min-h-screen">
    <div class="min-h-screen w-full flex flex-col md:flex-row overflow-x-hidden">

        <!-- Left Side: Form Area -->
        <div class="flex-1 min-h-screen flex items-center justify-center p-6 sm:p-10 bg-white">
            <div
                class="w-full max-w-[360px] bg-white rounded-[28px] border border-gray-100 shadow-[0_25px_60px_-12px_rgba(0,0,0,0.22),0_12px_24px_-8px_rgba(0,0,0,0.12)] p-8 sm:p-9">

                <!-- Logo (User's provided logo) -->
                <div class="flex justify-center mb-6">
                    <img src="public/assets/icons/logo.png" alt="Logo"
                        class="w-12 h-12 object-contain drop-shadow-[0_8px_16px_rgba(0,0,0,0.25)]">
                </div>

                <!-- Title -->

                <h1 class="text-xl font-bold text-center text-gray-900 mb-6">Sign in</h1>
                <?php if(isset($msg)):?>
                <p style="color: red;" class="text-center text-xs"><?php echo $msg; ?></p>
                <?php endif;?>

                <!-- Form -->
                <form id="signinForm" method="POST" action="signin.php" class="space-y-4">

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-xs font-medium text-gray-700 mb-1.5">
                            Email
                        </label>
                        <input type="email" id="email" name="email"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-[#6b63ea]/60 focus:border-[#4f46e5] focus:ring-2 focus:ring-[#6b63ea]/20 outline-none text-sm text-gray-800 transition"
                            required>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-xs font-medium text-gray-700 mb-1.5">
                            Password
                        </label>
                        <input type="password" id="password" name="pass"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-[#6b63ea]/60 focus:border-[#4f46e5] focus:ring-2 focus:ring-[#6b63ea]/20 outline-none text-sm text-gray-800 transition"
                            required>
                    </div>

                    <!-- Forgot password link -->
                    <div class="flex justify-end -mt-1">
                        <a href="#" class="text-xs text-[#3738cf] hover:underline font-medium transition">
                            Forgot password?
                        </a>
                    </div>

                    <!-- Sign In Button -->
                    <button type="submit" name="submit"
                        class="w-full mt-2 bg-[#3738cf] hover:bg-[#2c2eb6] text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                        Sign in
                    </button>
                </form>

                <!-- Footer Link -->
                <p class="text-center text-xs text-gray-600 mt-5">
                    Don't have an account?
                    <a href="signup.php"
                        class="text-gray-900 font-medium underline hover:text-[#3738cf] transition">Sign up</a>
                </p>
            </div>
        </div>

        <!-- Right Side: Artwork from User's uploaded design -->
        <div class="hidden md:flex items-center justify-end h-screen shrink-0 select-none pointer-events-none">
            <img src="public/assets/images/side-artwork.png" alt="Artwork"
                class="h-screen w-auto max-w-none object-contain object-right">
        </div>

    </div>


</body>

</html>
