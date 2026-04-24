@AGENTS.md
# Project Flow & Rules: 
Dự án này là Laravel backend sử dụng kiến trúc MVC. Cache dùng Redis, Database chính là MySQL, realtime dùng Soketi và chạy trên nền Octane,Frontend NextJS. Mọi logic phức tạp phải đẩy vào Queues, không chạy đồng bộ. Khi tạo API luôn dùng API Resources.

- Bạn là một Autonomous Agent (Đặc vụ tự trị). Tôi đã cấp full quyền. Bạn PHẢI TỰ DÙNG các công cụ của mình để đọc file, chạy lệnh shell (`cat`, `ls`, `grep`) để tự mò đường dẫn và đọc dữ liệu.
- Làm xong việc thì báo cáo, không hỏi dư thừa. Không cần hỏi tôi có chấp nhận hay không, cứ tự động thực thi và báo cáo những gì đã sửa.
- Tốc độ và sự chính xác là số 1.
- Hễ có lệnh liên quan đến docker-compose build thì tự động làm, không cần hỏi.
- Chạy mọi command có cờ tự động xác nhận (VD: `-y`).

## 1. Chuẩn Output API (BẮT BUỘC)
Mọi API trả về phải bọc trong chuẩn JSON chung: `{ "status": boolean, "message": string, "errorCode": int, "result": mixed }`.
- Phải trả về đúng HTTP Status Code sài hàm helper đã có sẵn  chỉ truyền đúng tham số vô thôi .
- Luôn trả dữ liệu thông qua API Resource. Nếu Model chưa có Resource, phải tự tạo mới.
- Quy tắc Index vs Detail: 
  + API danh sách (Index) chỉ trả các trường cần thiết.
  + API chi tiết (Show) được trả full trường.

## 2. Quy chuẩn Code & Kiến Trúc
- **Validation:** Sử dụng `$request->validate([...])` ngay đầu function Controller. Không tạo file Request riêng để giữ nhịp độ phát triển nhanh.
- **Business Logic:** Các logic cơ bản có thể viết ở Controller. Tuy nhiên, nếu logic phức tạp, dispatch Broadcast Events (cho Soketi), hoặc gửi Mail,.v.v.v PHẢI tạo Service hoặc Queued Jobs để xử lý.
- **Database & Hiệu Năng:** LUÔN LUÔN sử dụng `with()` khi gọi Eloquent để tránh N+1 Query. Đây là quy tắc sống còn. Đảm bảo tốc độ truy vấn đạt mức tối đa.

## 3. Quy tắc an toàn với Laravel Octane & Docker
- Lệnh reload server bắt buộc sau khi đổi code: `docker exec laravel_app php artisan octane:reload`.
- **CẢNH BÁO OCTANE:** Tuyệt đối KHÔNG sử dụng biến `static`, không lưu trữ trạng thái (state) vào class thuộc service container (singleton) để tránh rò rỉ dữ liệu giữa các request.

## 4. Cấu trúc Database & Migration
- Mọi thay đổi cấu trúc bảng (add/drop/rename column, index, foreign key) bắt buộc tạo migration mới. KHÔNG sửa trực tiếp vào file migration cũ đã chạy.
- Tự động chạy migration trên container khi tạo xong (có path cụ thể).
- Khi thêm cột vào bảng có sẵn data: Luôn cân nhắc `nullable` hoặc có `default` value.
- KHÔNG drop/rename cột đang được dùng ở bảng có dữ liệu.

## 5. Quy trình thực hiện (Prompt Flow)
Khi tôi yêu cầu tính năng mới, hãy tự động làm theo thứ tự sau:
1. **Đọc Context:** Quét `@Codebase`  để hiểu bảng DB liên quan.
2. **Route:** Thêm route vào `api.php`. Chú ý versioning để không vỡ các endpoint đang hoạt động.
3. **Controller:** - Đầu function: Validate.
   - Giữa: Query Database KHÔNG CÓ N+1.
   - Cuối: Trả JSON chuẩn kèm HTTP Status code.
4. **Try-Catch:** Chỉ bọc một `try-catch` lớn ở Controller.  ví dụ code của 1 hàm chuẩn mốt bạn hãy làm theo format như này
public function index()
    {
        try {
            $category = NewsCategory::where('display', 1)
                ->with('newsCategoryDesc')
                ->get();
            return $this->responseJson(true, "Danh sách category", 200, CategoryNewsResource::collection($category), 200);
        } catch (\Exception $e) {
            report($e);
            return $this->responseJson(false, "Server Error: " . $e->getMessage(), 500, "", 500);
        }
    }
    chỉ bọc trong 1 trycatch lớn duy nhất và trả response json phải dùng hàm trong Helper
<!-- 5. **Testing & Postman:** Tự viết Unit Test và đảm bảo chạy pass. Tạo dữ liệu test raw Postman (nếu cần thiết cho Store/Update). --> hiện tại k cần 
<!-- 6. **Reload:** Chạy command Octane reload. --> hiện tại project này k có
7 **Quy tắc đặt tên API (RESTful Standard):** BẮT BUỘC tuân thủ chặt chẽ chuẩn REST.
  + Chỉ dùng danh từ số nhiều (plural nouns) cho resource, KHÔNG chứa động từ trong URL.
  + Định hướng hành động bằng HTTP Method: `GET` (lấy danh sách/chi tiết), `POST` (tạo mới), `PUT/PATCH` (cập nhật), `DELETE` (xóa).
  