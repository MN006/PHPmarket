<?php
    include "connect.php";

    if (isset($_POST["submit"])){
        $email = $_POST["email"];
        $pass = $_POST["pass"];
        $confirm_pass = $_POST["confirm_pass"];
        // Public registration can create customer or seller accounts, never admins.
        $role = $_POST["role"] ?? '';

        if (!in_array($role, ['customer', 'seller'], true)) {
            $msg = "Invalid account type";
        } elseif($pass == $confirm_pass){
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sss", $email, $hash, $role);
            $success = mysqli_stmt_execute($stmt);

            if ($success) {
                header("Location: signin.php");
                exit;
            } else {
                $msg = "Signup Failed :(";
            }
        }
        else {
            $msg = "Passwords are not matching";
        }
    }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign up</title>
    <link rel="stylesheet" href="css/output.css">
</head>

<body class="bg-white text-gray-900 antialiased min-h-screen">
    <div class="min-h-screen w-full flex flex-col md:flex-row overflow-x-hidden">

        <div class="flex-1 min-h-screen flex items-center justify-center p-6 sm:p-10 bg-white">
            <div
                class="w-full max-w-[360px] bg-white rounded-[28px] border border-gray-100 shadow-[0_25px_60px_-12px_rgba(0,0,0,0.22),0_12px_24px_-8px_rgba(0,0,0,0.12)] p-8 sm:p-9">

                <div class="flex justify-center mb-6">
                    <img src="public/assets/icons/logo.png" alt="Logo"
                        class="w-12 h-12 object-contain drop-shadow-[0_8px_16px_rgba(0,0,0,0.25)]">
                </div>

                <!-- Title -->
                <h1 class="text-xl font-bold text-center text-gray-900 mb-6">Sign up</h1>

                <?php if(isset($msg)): ?>
                <p style="color: red;" class="text-center text-xs"><?php echo $msg ?></p>
                <?php endif; ?>
                <form id="signupForm" method="POST" action="signup.php" class="space-y-4">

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

                    <!-- Confirm Password -->
                    <div>
                        <label for="confirm_password" class="block text-xs font-medium text-gray-700 mb-1.5">
                            Confirm password
                        </label>
                        <input type="password" id="confirm_password" name="confirm_pass"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-[#6b63ea]/60 focus:border-[#4f46e5] focus:ring-2 focus:ring-[#6b63ea]/20 outline-none text-sm text-gray-800 transition"
                            required>
                    </div>

                    <!-- Role -->
                    <div>
                        <label for="role" class="block text-xs font-medium text-gray-700 mb-1.5">
                            Role
                        </label>
                        <div class="relative">
                            <select id="role" name="role"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-[#6b63ea]/60 focus:border-[#4f46e5] focus:ring-2 focus:ring-[#6b63ea]/20 outline-none text-sm text-gray-800 bg-white appearance-none pr-9 cursor-pointer transition"
                                required>
                                <option value="customer" selected>Customer</option>
                                <option value="seller">Seller</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-gray-500">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 9l-7 7-7-7" />
                                </svg>
                            </div>
                        </div>
                    </div>

                    <!-- Sign Up Button -->
                    <button type="submit" name="submit"
                        class="w-full mt-2 bg-[#3738cf] hover:bg-[#2c2eb6] text-white font-medium py-2.5 px-4 rounded-xl text-sm transition shadow-sm">
                        Sign up
                    </button>
                </form>

                <!-- Footer Link -->
                <p class="text-center text-xs text-gray-600 mt-5">
                    Already have an account?
                    <a href="signin.php"
                        class="text-gray-900 font-medium underline hover:text-[#3738cf] transition">Sign in</a>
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
