"use client";

import { FormEvent, useState } from "react";
import { useRouter } from "next/navigation";
import { register } from "@/lib/api-client";

export default function RegisterForm() {
  const router = useRouter();
  const [name, setName] = useState("");
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");
    setSubmitting(true);

    try {
      await register(name, username, password, passwordConfirmation);
      router.push("/chiadiem");
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Đăng ký thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      <div>
        <label htmlFor="name" className="mb-2 block text-sm font-bold text-slate-700">
          Họ và tên
        </label>
        <input
          id="name"
          name="name"
          type="text"
          value={name}
          onChange={(event) => setName(event.target.value)}
          required
          className="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none ring-blue-400 focus:ring-2"
        />
      </div>

      <div>
        <label htmlFor="username" className="mb-2 block text-sm font-bold text-slate-700">
          Username
        </label>
        <input
          id="username"
          name="username"
          type="text"
          value={username}
          onChange={(event) => setUsername(event.target.value)}
          required
          className="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none ring-blue-400 focus:ring-2"
        />
      </div>

      <div>
        <label htmlFor="password" className="mb-2 block text-sm font-bold text-slate-700">
          Mật khẩu
        </label>
        <input
          id="password"
          name="password"
          type="password"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          required
          className="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none ring-blue-400 focus:ring-2"
        />
      </div>

      <div>
        <label htmlFor="password_confirmation" className="mb-2 block text-sm font-bold text-slate-700">
          Xác nhận mật khẩu
        </label>
        <input
          id="password_confirmation"
          name="password_confirmation"
          type="password"
          value={passwordConfirmation}
          onChange={(event) => setPasswordConfirmation(event.target.value)}
          required
          className="w-full rounded-2xl border border-slate-300 px-4 py-3 outline-none ring-blue-400 focus:ring-2"
        />
      </div>

      {error ? <p className="text-sm font-semibold text-red-600">{error}</p> : null}

      <button
        type="submit"
        disabled={submitting}
        className="w-full rounded-2xl bg-blue-600 py-3 font-black text-white transition-colors hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70"
      >
        {submitting ? "Đang đăng ký..." : "Đăng ký"}
      </button>
    </form>
  );
}
