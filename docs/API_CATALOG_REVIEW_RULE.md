# Rule review API Catalog

Đây là chuẩn bắt buộc cho mọi vòng review hoặc bổ sung nội dung trong `api-catalog`. Một bài chỉ được đánh dấu đạt khi vượt qua cả ba lớp: cấu trúc, chất lượng kiến thức và bằng chứng.

## Nguyên tắc cốt lõi

> Mỗi API là một đơn vị kiến thức có thể tra cứu độc lập. Người đọc phải biết API nhận gì, tạo ra gì, chạy ở boundary nào, nên dùng khi nào, không nên dùng khi nào và failure mode quan trọng là gì.

Không được đánh dấu đạt chỉ vì bài có nhiều heading, nhiều dòng code hoặc đã có bảng overview. Độ dài chỉ có giá trị khi làm rõ contract hoặc quyết định kỹ thuật.

## Template bắt buộc cho API card

Mỗi API hoặc nhóm API chỉ được gộp khi chúng có cùng contract và khác biệt đã được giải thích trong cùng card. Nếu khác lifecycle, failure mode hoặc cách chọn, phải tách card.

```markdown
#### `API(...)`

```php
$result = API(...);
// Output: giá trị/side effect cụ thể, có thể dùng làm tiêu chí kiểm chứng.
```

**Bản chất.** API làm gì, nhận input nào, trả output nào, chạy ở lifecycle/boundary nào.

**Khi dùng.** Use case cụ thể và lý do chọn API này.

> [!NOTE]
> Kỳ vọng kiểm chứng, failure mode hoặc trade-off cụ thể của chính API này.
```

Card đạt chuẩn phải thỏa tất cả điều kiện sau:

- Heading gọi đúng API; không dùng tên section chung chung, placeholder hoặc heading đánh số.
- Code sample gọi chính API trong heading, đặt ngay sau heading.
- Code sample có `Output:` hoặc comment output tương đương; output phải mô tả giá trị, state change hoặc side effect quan sát được.
- `Bản chất` giải thích semantics, input/output và lifecycle; không chỉ paraphrase tên method.
- `Khi dùng` nêu use case và điều kiện chọn API; phải có boundary “không dùng khi” nếu API dễ bị dùng sai.
- Alert phải chứa ít nhất một expected outcome, failure mode, security boundary, concurrency/lifecycle risk hoặc trade-off có thể kiểm chứng.
- Note không được chỉ là “hãy test”, “dùng khi cần”, “kiểm tra version” hoặc “phù hợp tùy trường hợp”. Một note hợp lệ phải chuyển được thành tiêu chí kiểm chứng, reproduction case hoặc quyết định kiến trúc.
- Không dùng nhãn tiếng Anh lặp lại để mở đầu note. Viết thẳng expected outcome, điều kiện thất bại, cách kiểm tra hoặc quyết định sử dụng bằng tiếng Việt tự nhiên.

## Coverage và tính duy nhất

- Mọi API trong bảng overview phải có card riêng hoặc được ghi rõ là nhóm có cùng contract.
- API xuất hiện trong sample/prose nhưng có lifecycle hoặc risk riêng phải được tách thành card; không để người đọc tự suy luận từ ví dụ tổng hợp.
- Không lặp nguyên văn `Bản chất`, `Khi dùng`, note hoặc sample giữa các card.
- Một API chỉ có một card làm nguồn giải thích chính. Section “Chọn nhanh” và “So sánh” chỉ tóm tắt quyết định, không copy lại toàn bộ card.
- Bảng so sánh phải trả lời “chọn API nào trong tình huống nào” và nêu trade-off/failure mode; không dùng hàng giả như “API gần nghĩa” hoặc “đọc phần bên dưới”.

## Chiều sâu chuyên môn tối thiểu

Khi phù hợp với domain, review phải kiểm tra các chiều sau:

| Chiều | Câu hỏi bắt buộc |
| --- | --- |
| Contract | Input hợp lệ là gì? Output/side effect quan sát được là gì? |
| Lifecycle | Chạy sync hay async? Trước/sau commit? Scope request/job/worker nào? |
| Failure | Exception, timeout, missing resource, partial success hoặc retry sẽ ra sao? |
| Consistency | Có stale state, duplicate, redelivery, race, ordering hoặc idempotency risk không? |
| Security | Có auth, tenant, XSS, SSRF, secret, PII, path hoặc untrusted input boundary không? |
| Performance | Có memory, query, payload, queue age, provider latency hoặc cache stampede risk không? |
| Comparison | API gần nghĩa khác nhau ở contract nào và khi nào phải chọn cái còn lại? |
| Test tiêu chí kiểm chứng | Có input, expected output và negative case đủ cụ thể để viết test không? |

Không phải API nào cũng cần viết dài về mọi chiều, nhưng chiều nào có rủi ro thì không được bỏ qua hoặc thay bằng khẩu hiệu.

## Quy tắc Markdown và navigation

- Heading chỉ dùng text rõ nghĩa, không đánh số thủ công.
- Mỗi bài có TOC đơn giản, overview table và references ở cuối.
- Alert phải có một dòng trống trước block để renderer hiển thị đúng.
- Code fence phải cân bằng; mọi code block có output marker.
- Không để phần API chi tiết bị dồn xuống cuối bài sau comparison/reference.
- Link TOC phải trỏ tới anchor thực tế; link nội bộ phải resolve được.
- Icon link chỉ dùng ở link tham khảo khi convention của bài yêu cầu; không thêm icon vào phần nội dung để trang trí.

## Security và boundary review

Mọi input đến từ user, URL, file, HTML, Markdown, locale, path, tenant hoặc browser phải được truy vết tới boundary xử lý. Review phải chỉ rõ:

- validation nào xảy ra trước API;
- authorization/tenant check nằm ở đâu;
- API có escape, sanitize, encode hay chỉ transform dữ liệu;
- failure có làm lộ path, secret, PII hoặc parser/provider response không;
- output có được cache/share/retry ở scope khác không.

Không được mô tả `fake`, `assertion`, `render`, `cache`, `queue` hoặc `format` như bằng chứng delivery, authorization, durability hay business correctness nếu API không cung cấp guarantee đó.

## Bằng chứng và trạng thái

Mỗi kết luận phải phân biệt:

- **Static evidence:** đọc source/docs/Markdown và suy ra contract.
- **Runtime evidence:** đã chạy test/app/driver cụ thể.
- **Unverified:** chưa kiểm chứng vì thiếu app, dependency, driver, provider, browser hoặc topology.

`api-level-wave-2` chỉ có nghĩa nội dung đã được review từng API theo rule này ở mức editorial contract. Nó không có nghĩa đã chứng minh behavior trên production, queue backend, database engine, native image driver, browser hoặc external provider.

## Quality gate trước khi đánh dấu đạt

### Kiểm tra thủ công

- [ ] Overview API đã đối chiếu với card và sample/prose.
- [ ] Mỗi card có sample đúng API, output, bản chất, khi dùng và alert riêng.
- [ ] Không còn note generic, sample copy hoặc bảng comparison placeholder.
- [ ] Đã review failure, security, lifecycle, performance và consistency risk phù hợp chủ đề.
- [ ] Heading không đánh số; TOC, link nội bộ và references đúng vị trí.
- [ ] Matrix/scorecard phản ánh đúng words, headings, cards, code blocks, alerts và status.

### Kiểm tra tĩnh

Tối thiểu phải chạy:

```sh
git diff --check
```

Và kiểm tra tự động cho từng bài:

- code fence là số chẵn;
- không có heading đánh số;
- mọi code block có `Output:`;
- mọi API card bắt đầu bằng code block;
- mọi API card có `Bản chất`, `Khi dùng` và Markdown alert;
- không còn marker như `Contract sketch`, `API này thuộc section`, `Đây là card tra cứu` hoặc `Kết quả mong đợi` chung chung;
- mọi TOC anchor resolve được.

### Kiểm tra runtime khi có thể

Chỉ ghi “đã verify” khi thực sự chạy được test/app/driver tương ứng. Với behavior phụ thuộc môi trường, phải ghi rõ matrix version/driver/provider và không thay runtime evidence bằng sample Markdown.

## Quy trình review chuẩn

1. Đọc toàn bộ bài và lập inventory API từ overview, headings, sample và prose.
2. Chấm từng card theo template; đánh dấu card thiếu contract, output, failure mode hoặc note duy nhất.
3. Sửa nội dung theo API contract, không sửa bằng cách nhân bản template.
4. Rút gọn phần trùng và viết lại bảng comparison theo quyết định sử dụng.
5. Chạy static quality gate và cập nhật matrix/scorecard.
6. Ghi rõ runtime evidence và giới hạn chưa kiểm chứng trong review report.

Nếu một card không giúp người đọc viết được code đúng hơn, dự đoán được failure hoặc chọn đúng API hơn, card đó chưa đạt dù cấu trúc Markdown hoàn chỉnh.
