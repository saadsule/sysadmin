<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — FCCP Transport Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#f6f7f9] flex items-center justify-center p-4">
    <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 p-7 shadow-xs space-y-5">
        <div>
            <span class="inline-block rounded-lg bg-emerald-900 px-2.5 py-1 text-xs font-bold text-amber-200">FCCP</span>
            <h1 class="mt-3 text-xl font-bold text-slate-900">Transport Management System</h1>
            <p class="text-xs text-slate-500">Sign in with your FCCP role account</p>
        </div>

        @if ($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 p-3 text-xs text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email', 'superadmin@fccp.gov.pk') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" value="password123" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
            </div>
            <button type="submit" class="w-full rounded-xl bg-emerald-900 hover:bg-emerald-800 py-2.5 text-sm font-semibold text-white cursor-pointer">
                Sign In
            </button>
        </form>

        <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3 text-[11px] text-slate-600 space-y-1">
            <p class="font-semibold text-slate-800">Seeded Role Logins (password: <code class="font-mono">password123</code>):</p>
            <p><span class="font-semibold">Superadmin:</span> superadmin@fccp.gov.pk</p>
            <p><span class="font-semibold">Administrator:</span> admin@fccp.gov.pk</p>
            <p><span class="font-semibold">Staff:</span> staff@fccp.gov.pk</p>
            <p><span class="font-semibold">Driver:</span> driver@fccp.gov.pk</p>
        </div>
    </div>
</body>
</html>