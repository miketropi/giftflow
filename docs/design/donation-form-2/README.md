# Donation Form v2 (`giftflow_donation_form_2`): UI Spec

Spec cho form donate mới, frontend React. Logic giữ theo `giftflow_donation_form` (v1). Giai đoạn này chỉ là spec, chưa implement.

## Files

| File | Nội dung |
|------|----------|
| `donation-form-2-spec.excalidraw` | Wireframe desktop, mobile, chú thích 1–10, flow D, validation E, hooks F, animation G |
| `donation-form-2-spec.png` | Ảnh preview của file trên |
| `README.md` | File này: chi tiết flow, validation, hooks, filters, animation, icon, tokens |

Mở file trên Excalidraw local (`http://localhost:3000/`). Canvas đã được đồng bộ sẵn (212 element).

## 1. Chế độ hiển thị

Một component React, hai cách mount:

| Chế độ | Cách kích hoạt | Mount |
|--------|----------------|-------|
| **Inline** | `[giftflow_donation_form_2 campaign_id=ID]` hoặc block | Server render template, React mount vào `.giftflow-form[data-campaign-id]` |
| **Popup** | Nút `[data-giftflow-donate campaign_id=ID]` (có thể kèm `data-amount`) | AJAX lấy HTML → `GiftFlowModal` → inject → React mount |

Cả hai dùng chung một template và một bộ JS. Popup không tạo bản sao logic.

## 2. Flow

Lane D trong spec vẽ 3 đường:

1. **Inline:** Shortcode/Block → server render template (data giống v1) → React mount → event `giftflow:form:mounted`.
2. **Popup:** Nút trigger → AJAX `giftflow_get_campaign_donation_form` với `form=2` và nonce `giftflow_common_nonce` → `GiftFlowModal` mở và inject HTML → React mount → event `giftflow:form:open`, rồi `giftflow:form:mounted`.
3. **Submit (chung):** React validate client → event `giftflow:beforeSubmit` → AJAX `giftflow_donation_form` (nonce `giftflow_donation_form`) → `Forms::process_donation()` → `giftflow:success` hoặc `giftflow:error`.

**Quyết định:** tái sử dụng endpoint và action của v1 (chỉ thêm tham số `form=2`), không tạo route mới. Nhờ vậy logic server không bị nhân đôi.

**Thứ tự mount:** giống v1. `donationFormLoaded` bắn sau khi panel thanh toán hiển thị, để Stripe/PayPal JS mount được element.

## 3. Validation

### Client (React), chạy khi blur và khi submit

| Trường | Rule | Thông báo |
|--------|------|-----------|
| Amount | Số, > 0, trong `[min_amount, max_amount]` (`giftflow_general_options`) | Dưới ô số tiền |
| Amount custom | Tối đa 2 số thập phân (step 0.01) | Dưới ô số tiền |
| Amount (campaign tắt custom) | Chỉ chấp nhận preset | Chỉ cho chọn chip |
| Donation type recurring | Chỉ khi campaign bật `_recurring` | Ẩn card recurring |
| Name | Bắt buộc, trim, tối đa 100 ký tự | Dưới field |
| Email | Bắt buộc, đúng định dạng (`validateValue('email')`) | Dưới field |
| Message | Tối đa 500 ký tự, không bắt buộc | Đếm ký tự |
| Reward | Cần đăng nhập, đủ minimum, còn hàng | Trạng thái trên card (`belowMin`, `unavailable`) |
| Reward + Bank transfer | Chặn ở UI (rule Pro) | Hiện thông báo trên bar reward |
| Payment method | Gateway phải đang bật và hỗ trợ type đã chọn | Ẩn hoặc disable card |
| Card (Stripe) | Lỗi lấy từ Stripe Elements | Dưới field card |

### Server (`Forms::validate_donation_data`), luôn chạy lại

- Amount > 0, ≥ min, ≤ max.
- Campaign phải `publish`, không `closed` hoặc `pending`.
- Name và email hợp lệ, `payment_method` không rỗng.
- `donation_type` khớp `_one_time` hoặc `_recurring`.
- Campaign tắt custom thì amount phải thuộc preset.
- Nonce `giftflow_donation_form`, reCAPTCHA nếu bật.
- **Bổ sung so với v1:** kiểm tra gateway đang bật (v1 chưa kiểm tra).
- Reward: `CheckoutExtension::prepare()` (Pro validate thêm eligibility).

### Trạng thái lỗi

- Lỗi field: hiển thị inline, `aria-invalid="true"`, focus field đầu tiên lỗi, animation shake.
- Lỗi server: banner trên CTA, map theo `code` trong JSON response.
- Đang gửi: CTA disabled và có spinner, chặn double submit (giữ trạng thái đến khi có response).
- Mạng lỗi hoặc timeout: thông báo chung, giữ dữ liệu đã nhập.

## 4. Hooks và filters

### Giữ nguyên từ v1 (PHP)

| Loại | Tên | Tham số |
|------|-----|---------|
| filter | `giftflow_form_donation_types` | `$types`, `$campaign_id` |
| filter | `giftflow_form_donation_form_atts` | `$atts`, `$campaign_id` |
| filter | `giftflow_donation_form_amount_step` | `$step` |
| action | `giftflow_donation_form_before_form` | `$args` |
| action | `giftflow_donation_form_before_donor_information` | — |
| action | `giftflow_donation_form_after_donor_information` | — |
| action | `giftflow_donation_form_after_payment_method` | `$args` |
| action | `giftflow_donation_form_after_form` | `$args` |
| filter | `giftflow_donation_form_payment_method_supports_class` | `$class`, `$supports`, `$method` |
| filter | `giftflow_donation_form_fields` | `$fields` |
| action | `giftflow_donation_form_before_process_donation` | `$fields` |
| filter | `giftflow_checkout_extension_prepare` | `$extension`, `$fields`, `$context` |
| action | `giftflow_checkout_extension_bound` / `_failed` | — |

### Mới cho v2 (CustomEvent trên `document`, có `detail`)

| Event | Detail | Ghi chú |
|-------|--------|---------|
| `giftflow:form:mounted` | `{form, campaignId}` | Sau khi React mount xong |
| `giftflow:form:open` | `{campaignId}` | Chỉ popup |
| `giftflow:form:close` | `{reason}` | `x`, `overlay`, `escape`, `success` |
| `giftflow:amount:change` | `{amount, type}` | |
| `giftflow:reward:select` | `{rewardId}` | Pro |
| `giftflow:payment:change` | `{method}` | |
| `giftflow:beforeSubmit` | `{fields, resolve, reject}` | Cancelable, hỗ trợ async |
| `giftflow:success` | `{donationId}` | |
| `giftflow:error` | `{code, message}` | |

**Tương thích:** vẫn bắn `donationFormLoaded` và hỗ trợ `initDonationForm` của v1, để Stripe/PayPal JS và các bản tích hợp cũ không bị gãy.

## 5. Animation

| Tình huống | Chuyển động |
|------------|-------------|
| Mở inline | Fade-in + translateY 8px, 240ms |
| Mở popup desktop | Overlay fade 200ms, card scale .96 → 1, 240ms ease-out |
| Mở mobile | Bottom sheet slide-up 280ms, `cubic-bezier(.2,.8,.2,1)` |
| Đóng | Đảo ngược, 180ms |
| Chọn type / amount / reward | Scale 1 → 1.02 → 1, 150ms |
| Reward accordion | Height auto, 200ms |
| Đổi step / section | Opacity + translate 6px, 180ms |
| Progress bar | Width 0 → 39.58% trong 600ms khi mount |
| Lỗi field | Shake 3px × 2, 240ms, border đỏ |
| CTA đang gửi | Spinner 800ms linear loop |
| `prefers-reduced-motion` | Bỏ transform, giữ opacity |

## 6. Bo góc (radius)

Excalidraw chỉ có roundness adaptive (type 3), nên spec dùng cùng một loại cho mọi shape bo góc. Giá trị px dưới đây là đích khi implement CSS:

| Token | px | Áp dụng |
|-------|----|---------|
| `--gf2-radius-modal` | 20 | Modal, mobile sheet, panel trái/phải |
| `--gf2-radius-card` | 12 | Donation type card, reward card, payment card, accordion |
| `--gf2-radius-control` | 8 | Input, chip amount, CTA, card number |
| `--gf2-radius-pill` | 999 | Radio, nút đóng X, dot |

Header và footer sticky mobile bo góc cùng role như modal (type 3). Không còn góc vuông nào.

## 7. Icon

Mọi icon dùng SVG Lucide, lấy từ `lucide-react` 0.544.0 (đã có trong repo). Stroke 2, `currentColor`, kích thước 12–20px.

| Icon | Dùng ở đâu |
|------|-----------|
| `info` | Gợi ý min/max, gợi ý reward, gợi ý loại donate |
| `x` | Nút đóng modal |
| `chevron-down` | Accordion reward (mobile) |
| `gift` | Nhãn "Your reward" (mobile) |
| `credit-card` | Ô số thẻ, và icon Stripe |
| `lock` | Ghi chú bảo mật dưới CTA |
| `arrow-right` | CTA "Complete Donation" |
| `repeat` | Card Recurring (dự kiến) |
| `heart` | Card One-time (dự kiến) |
| `wallet` | Phương thức PayPal (dự kiến) |
| `landmark` | Phương thức Bank transfer (dự kiến) |
| `circle-alert` | Icon lỗi validation (dự kiến) |
| `eye-off` | Checkbox ẩn danh (dự kiến) |

## 8. Parity với v1

- Shortcode `campaign_id`, `default_amount`: giữ.
- Gateway lọc theo `is_enabled()`: giữ.
- Donation types one-time và recurring: giữ.
- User đã login: prefill và readonly name/email: giữ.
- Các field `donor_name`, `donor_email`, `donor_message`, `anonymous_donation`, `campaign_id`, `wp_nonce`, `recurring_interval`: giữ đúng tên.
- Panel thank-you (`donation-form-thank-you.php`) và panel error (`donation-form-error.php`): dùng lại.
- Hook reCAPTCHA, hook P2P (`before_form`), hook Rewards (`before_donor_information`): giữ.
- Thêm mới: kiểm tra gateway đang bật ở server.

## 9. Câu hỏi mở

1. Reward card với guest: hiển thị mờ (như spec) hay ẩn hoàn toàn?
2. Mobile có giữ 2 bước như v1 không, hay đi theo 1 trang như desktop?
3. Palette: dùng palette của mockup hay token hiện tại của plugin (`#000`, `#10B981`)?
4. Nút X trên header mobile: đóng modal hay quay lại bước trước?
5. Popup có cần giữ trạng thái khi đóng rồi mở lại (cùng campaign) không?

## 10. Ghi chú render

- Renderer của skill Excalidraw tải `@excalidraw/excalidraw` từ esm.sh không pin version, và bản hiện tại lỗi 404 ở một dependency con. PNG được render bằng bản pin `0.18.0`.
- Canvas `localhost:3000` nhận scene qua `POST /api/elements/sync` và icon qua `POST /api/files`. Refresh trang để thấy bản mới.

## 11. Trạng thái và điều kiện (preview trên canvas, khối H)

| Mã | Điều kiện | Thay đổi UI |
|----|-----------|-------------|
| H1 | Amount ngoài [min, max]; email sai định dạng | Viền đỏ, thông báo inline dưới field, CTA disabled |
| H2 | Server trả lỗi; đang gửi | Banner đỏ trên CTA giữ dữ liệu; CTA chuyển "Đang xử lý...", field bị khóa |
| H3 | Payment = Stripe | Hiện Name on card và card number (Stripe Elements) |
| H4 | Payment = PayPal | Ẩn card fields, hiện thông báo chuyển sang PayPal, CTA "Continue with PayPal" |
| H5 | Payment = Bank transfer | Hiện thông tin chuyển khoản, reward bị khóa, CTA "Confirm donation" |
| H6 | Reward = Physical | Hiện địa chỉ giao hàng (địa chỉ, thành phố, mã bưu chính, quốc gia) |
| H7 | Reward = Digital | Không hỏi địa chỉ; ghi chú link gửi qua email |
| H8 | Reward = Recognition (Badge, Certificate, Wall) | Hiện tên hiển thị và checkbox consent |
| H9 | Donation type = Recurring | Chip và CTA đổi sang Monthly; summary có icon `repeat` |
| H10 | Guest hoặc đã đăng nhập | Guest: reward mờ + Log in; đã login: chọn được reward |

Quy tắc cho các tổ hợp: reward chỉ có khi payment khác Bank transfer; reward Recognition chỉ hiện consent khi có reward; Physical chỉ hỏi địa chỉ khi có reward Physical.
