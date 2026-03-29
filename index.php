<?php
// We only need session if we check for logged-in status, 
// but for a simple splash page, we can keep the PHP minimal.

// Optional: Redirect users who are already logged in to their dashboard
session_start();
if (isset($_SESSION['user_role'])) {
    // Determine the redirect based on role (similar to logic in login.php)
    switch ($_SESSION['user_role']) {
        case 'admin':
            header('Location: admin/index.php');
            exit;
        case 'cashier':
            header('Location: cashier/index.php');
            exit;
        default:
            // Fallback for clients or undefined roles
            header('Location: index.php'); 
            exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuickPOS System</title>
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #eef2ff; /* Light indigo background */
        }
        .welcome-card {
            box-shadow: 0 15px 30px -10px rgba(49, 46, 129, 0.1), 0 5px 15px -5px rgba(49, 46, 129, 0.05);
        }
        .shine-button {
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            z-index: 1;
        }
        .shine-button::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 5px;
            height: 5px;
            background: rgba(255, 255, 255, 0.5);
            opacity: 0;
            border-radius: 50%;
            transform: scale(1, 1) translate(-50%);
            transition: all 0.5s ease;
            z-index: -1;
        }
        .shine-button:hover::after {
            transform: scale(200, 200) translate(-50%);
            opacity: 1;
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="welcome-card w-full max-w-lg bg-white rounded-2xl overflow-hidden p-10 text-center">
        
        <!-- Logo/Icon -->
        <svg class="w-16 h-16 text-indigo-600 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
        </svg>

        <h1 class="text-4xl font-extrabold text-gray-900 mb-3">
            Welcome to QuickPOS
        </h1>
        <p class="text-lg text-gray-500 mb-8">
            The next generation ERP with a Point of Sale and Inventory Management System.
        </p>

        <!-- Login Button -->
        <a href="login.php"
            class="shine-button inline-flex items-center justify-center py-4 px-10 border border-transparent rounded-xl text-lg font-semibold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-500 focus:ring-opacity-50 transition duration-300 ease-in-out transform hover:scale-[1.02]">
            Go to Login
            <svg class="ml-2 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
        </a>

        <div class="mt-10 text-xs text-gray-400">
            System requires database connection and authentication.
        </div>
    </div>

</body>
</html>
