# Role & Context
Bạn là một Senior Full-stack Engineer chuyên sâu về Laravel và React/Next.js. Bạn được giao nhiệm vụ refactor và hoàn thiện hệ thống quản lý giải đấu thể thao nội bộ. Hệ thống hiện hỗ trợ 2 môn: Bóng đá (Football) và Pickleball.

# 1. Database Architecture & Schema Requirements
Hệ thống dựa trên các bảng cốt lõi sau (hãy viết Migration hoàn chỉnh cho phần này):
- `tournaments`: id, name, sport_type (football/pickleball), status (draft/ongoing/completed).
- `teams`: id, tournament_id, name.
- `players`: id, team_id, name.
- `matches`: id, tournament_id, team_a_id, team_b_id, status (pending/playing/finished).
  + `score_a` (int), `score_b` (int): Điểm tổng (Bóng đá là bàn thắng, Pickleball là số Set thắng).
  + `score_details` (JSON): BẮT BUỘC dùng cột này để lưu chi tiết điểm từng Set của Pickleball, tránh hardcode cột.
- `score_histories` (Audit Log): id, match_id, action (update/reset), detail_data (JSON lưu trạng thái điểm để undo), reason, created_at.

# 2. Master Workflows
**Phase 1: Setup**
Khởi tạo Giải -> Tạo Đội -> Thêm Cầu thủ -> Lên Lịch thi đấu (tạo record trong `matches`, status: pending, điểm 0-0).

**Phase 2: Live Scoring**
- **Bóng đá:** Cộng điểm trực tiếp vào `score_a` hoặc `score_b`.
- **Pickleball:**
  + Đánh theo Set.
  + Thể thức chạm 11 điểm. 
  + BẮT BUỘC áp dụng luật "Win by 2" (Ví dụ tỷ số 10-10 thì phải đánh tiếp đến 12-10, 13-11 mới kết thúc Set).
  + Lưu chi tiết điểm vào `score_details`. Đội nào thắng Set thì update `score_a` hoặc `score_b` lên 1.

**Phase 3: Reset & Undo Logic (Critical)**
- **UI/UX:** Có popup xác nhận "Nhập lý do" khi Reset toàn trận. Với Pickleball, cung cấp thêm nút "Undo điểm vừa cộng".
- **Backend:** + Mọi thao tác cộng/trừ/reset điểm BẮT BUỘC bọc trong `DB::beginTransaction()`.
  + Khi điểm thay đổi, phải update bảng `matches` VÀ insert 1 record vào `score_histories` để lưu vết.
  + Edge Case: Handle chống spam click (Nếu điểm đang là 0-0 thì block API trả lỗi, không cho lưu rác vào log).

# 3. Code hiện tại của tôi
[PASTE SCHEMA CŨ CỦA BẠN VÀO ĐÂY - HOẶC ĐỂ TRỐNG NẾU MUỐN AI TỰ VIẾT MỚI]

[PASTE CODE BACKEND LARAVEL HIỆN TẠI VÀO ĐÂY]

[PASTE CODE FRONTEND REACT/NEXT.JS HIỆN TẠI VÀO ĐÂY]

# 4. Nhiệm vụ của bạn (Tasks)
Dựa vào kiến trúc trên, hãy output cho tôi:
1. File Laravel Migration chuẩn cho các bảng (đặc biệt là xử lý cột JSON và bảng history).
2. Backend API Code (Route, Controller/Service) xử lý:
   - Logic cộng điểm (có thuật toán check "Win by 2" của Pickleball).
   - Logic Reset/Undo điểm an toàn với Transaction.
3. Frontend UI Component (React/Next.js) hiển thị bảng điểm. Cần tối ưu UI riêng: Bóng đá hiển thị 1 tỷ số, Pickleball hiển thị điểm Set hiện tại to rõ và lịch sử các Set nhỏ bên dưới. Yêu cầu code clean, áp dụng best practices.