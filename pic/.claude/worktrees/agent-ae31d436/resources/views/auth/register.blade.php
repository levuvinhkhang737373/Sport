<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng ký</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center px-4 py-8">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-xl p-8">
        <div class="mb-8 text-center">
            <h1 class="text-3xl font-black text-slate-900">Đăng ký</h1>
            <p class="text-sm text-slate-500 mt-2">Tạo tài khoản member để xem giải đấu</p>
        </div>

        <form method="POST" action="/register" class="space-y-5">
            @csrf
            <div>
                <label for="name" class="block text-sm font-bold text-slate-700 mb-2">Tên hiển thị</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required
                    class="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none focus:ring-2 ring-blue-400">
                @error('name')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="username" class="block text-sm font-bold text-slate-700 mb-2">Username</label>
                <input id="username" name="username" type="text" value="{{ old('username') }}" required
                    class="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none focus:ring-2 ring-blue-400">
                @error('username')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-bold text-slate-700 mb-2">Mật khẩu</label>
                <input id="password" name="password" type="password" required
                    class="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none focus:ring-2 ring-blue-400">
                @error('password')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-bold text-slate-700 mb-2">Nhập lại mật khẩu</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                    class="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none focus:ring-2 ring-blue-400">
            </div>

            <button type="submit"
                class="w-full rounded-2xl bg-blue-600 hover:bg-blue-700 text-white font-black py-3 transition-colors">
                Đăng ký
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">
            Đã có tài khoản?
            <a href="/login" class="font-bold text-blue-600 hover:text-blue-700">Đăng nhập</a>
        </p>
    </div>
</body>
</html>
