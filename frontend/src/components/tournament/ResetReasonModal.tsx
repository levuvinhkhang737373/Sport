"use client";

type ResetReasonModalProps = {
  open: boolean;
  title: string;
  submitting?: boolean;
  onCancel: () => void;
  onConfirm: (reason: string) => void;
};

export default function ResetReasonModal({ open, title, submitting = false, onCancel, onConfirm }: ResetReasonModalProps) {
  if (!open) {
    return null;
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 px-4">
      <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-lg">
        <h3 className="text-base font-black text-slate-800">{title}</h3>

        <form
          className="mt-4 space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const formData = new FormData(event.currentTarget);
            const reason = String(formData.get("reason") ?? "").trim();
            if (!reason) {
              return;
            }
            onConfirm(reason);
          }}
        >
          <textarea
            name="reason"
            required
            rows={4}
            placeholder="Nhập lý do"
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting}
          />

          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={onCancel}
              className="rounded-lg border bg-white px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50"
              disabled={submitting}
            >
              Hủy
            </button>
            <button
              type="submit"
              className="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-70"
              disabled={submitting}
            >
              Xác nhận
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
