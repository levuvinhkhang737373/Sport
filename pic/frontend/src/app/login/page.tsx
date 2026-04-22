import Link from "next/link";
import LoginForm from "@/components/auth/LoginForm";

export default function LoginPage() {
  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-100 px-4">
      <div className="w-full max-w-md rounded-3xl bg-white p-8 shadow-xl">
        <div className="mb-8 text-center">
          <h1 className="text-3xl font-black text-slate-900">Đăng nhập</h1>
          <p className="mt-2 text-sm text-slate-500">Vào hệ thống chấm điểm giải đấu</p>
        </div>

        <LoginForm />

        <p className="mt-6 text-center text-sm text-slate-500">
          Chưa có tài khoản?{" "}
          <Link href="/register" className="font-bold text-blue-600 hover:text-blue-700">
            Đăng ký
          </Link>
        </p>
      </div>
    </main>
  );
}
