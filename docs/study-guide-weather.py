"""Giải thích giá mưa cho đơn giao ngay và các ranh giới cập nhật báo giá."""
groups.append('Phí theo thời tiết')
sources.update({
 'priceconfig':('Cấu hình giá: khung giờ và hệ số thời tiết','app/Config/delivery-pricing.php'),
 'pricerelease':('Release giá đưa cấu hình vào bảng policy','app/Services/DistanceWeightPricingRelease.php'),
 'priceformula':('Đặc tả công thức khoảng cách/khối lượng','docs/DISTANCE-WEIGHT-PRICING-PROPOSAL.md'),
})

dq(7,'Lấy và phân loại thời tiết','Đơn giao ngay có tăng giá khi trời mưa không?',
 'Có. Khi lấy báo giá, backend lấy thời tiết tại điểm lấy hàng, chọn weather band của policy đang active rồi nhân hệ số vào cước. Theo cấu hình release trong source: NORMAL ×1, LIGHT_RAIN ×1,1, RAIN ×1,2. Đây là cơ chế khi tính quote, không phải tự tăng tiền của đơn đã chốt.',
 'GeoapifyMeteoPricingProvider::resolve gọi OpenMeteoWeatherService::current(pickup, now); OrderQuoteService::create đọc weather_price_bands theo policy ID và weather_condition rồi gọi total(subtotal,time,weather). Mức dùng thật là bản ghi DB đang active, không đọc trực tiếp mảng config cho mọi quote.',
 'Cùng tuyến/cân nặng/policy/khung giờ, cho provider fixture lần lượt NORMAL/LIGHT_RAIN/RAIN và so snapshot/tổng cước. Không dùng ba địa điểm/khung giờ khác nhau rồi kết luận chỉ có mưa làm giá đổi.',
 'geo weather quote priceconfig','Anh Thư giải thích quote; Minh Anh giải thích policy; Nhi biết phí đã chốt và không tự nâng giá khi nhận đơn.')
dq(7,'Lấy và phân loại thời tiết','Hệ thống biết đang mưa bằng gì? Có phải người dùng tự chọn “mưa”?',
 'Adapter Open-Meteo gọi API theo tọa độ điểm lấy hàng, đọc current.weather_code và thời gian quan sát. Code ánh xạ mã đó sang nhóm nội bộ. Người dùng không gửi một hệ số thời tiết tùy ý để quyết định giá.',
 'observe() yêu cầu weather_code, nhiệt độ, độ ẩm, lượng mưa và gió; condition(code) mới là hàm chọn NORMAL/LIGHT_RAIN/RAIN hoặc pause. OrderQuoteService whitelist trường đầu vào, không nhận weather_multiplier trong request tạo đơn.',
 'Sửa request gửi thêm weather_multiplier=1 khi provider trả RAIN; backend không được dùng nó thay policy. Thử code sai kiểu hoặc không nhận diện, kiểm lỗi rõ ràng.',
 'weather quote orders','Có đọc precipitation_mm thì giá tăng theo từng mm không? → Hiện không; code phân nhóm theo weather_code, không lấy mm mưa nhân trực tiếp vào tiền.')
dq(7,'Lấy và phân loại thời tiết','Những weather_code nào được xếp bình thường, mưa nhẹ và mưa?',
 'Ánh xạ hiện tại của SOMI: NORMAL gồm 0,1,2,3,45,48; LIGHT_RAIN gồm 51,53,61,80; RAIN gồm 55,63,65,81,82. Đây là nhóm phục vụ policy của project, không phải cứ mã lớn hơn thì nhân phí lớn hơn.',
 'OpenMeteoWeatherService::condition dùng các danh sách in_array(...,true). Nhóm nguy hiểm 56,57,66,67,71,73,75,77,85,86,95,96,99 gây WEATHER_SERVICE_PAUSED; mã ngoài các nhóm gây PRICING_CONTEXT_UNAVAILABLE.',
 'Test tối thiểu mã 0,61,65,95 và một mã không hỗ trợ; kiểm cả nhóm và HTTP lỗi. Mã 95 không được rơi về mưa thường rồi nhận đơn với hệ số cao hơn.',
 'weather meteodocs','Nếu API thêm mã mới thì nên làm gì? → Xem ý nghĩa tài liệu provider và cập nhật mapping/test có chủ đích, không tự mặc định NORMAL.')
dq(7,'Lấy và phân loại thời tiết','Mưa nguy hiểm hoặc dữ liệu quá cũ thì có tự lấy phí bình thường không?',
 'Không. current() chặn nhận giao mới khi delivery_paused; dữ liệu thời tiết cũ hơn 30 phút hoặc hơn thời điểm hiện tại 60 giây bị từ chối. Dịch vụ lỗi/thiếu dữ liệu phải báo chưa lấy được quote, không tự bịa thời tiết để nhận tiền.',
 'observe() kiểm code/time; current() chuyển unsafe thành 422 WEATHER_SERVICE_PAUSED. Admin có thể dùng observe() để hiển thị UNSAFE thay vì che trạng thái bằng lỗi. Context của quote còn kiểm observed_at riêng cho ngữ cảnh tuyến/giá.',
 'Giả lập timeout, mã nguy hiểm, dữ liệu cũ 31 phút, future timestamp bất hợp lý; kiểm không tạo quote hợp lệ bằng thời tiết NORMAL giả. Không nói mọi trường hợp mưa đều bị ngừng, chỉ nhóm mapping nguy hiểm.',
 'weather quote','“Ngừng nhận đơn mới” có nghĩa tự hủy mọi đơn đang giao không? → Không thấy cơ chế đó trong current(); không tự suy diễn sang vòng đời các đơn đã nhận.')

dq(7,'Công thức và ví dụ giá mưa','Hệ số mưa nhân vào phần nào của giá?',
 'Với rule khoảng cách/khối lượng: subtotal = base + max(km−km_gồm,0)×đơn_giá_km + max(kg−kg_gồm,0)×đơn_giá_kg. Tổng cước = ceil(subtotal × hệ_số_giờ × hệ_số_thời_tiết). Không chỉ nhân phần base; không cộng hệ số thời tiết vào số tiền như một khoản đồng cố định.',
 'DistanceWeightPrice::components trả subtotal chưa làm tròn tùy ý. OrderQuoteService::total dùng BCMath, nhân time rồi weather và làm tròn lên một lần ở tổng cuối. Snapshot giữ components và cả hai multiplier để giải thích.',
 'Dùng một trường hợp có cả extra km và extra kg; so total với công thức. Thử số thập phân và kiểm không làm tròn mỗi thành phần trước khi nhân toàn bộ.',
 'price quote priceformula','Nếu giờ cao điểm ×1,2 và trời mưa ×1,2 thì tăng 40% hay 44%? → ×1,44, tức tăng 44% trước ảnh hưởng làm tròn; không cộng 20%+20%.')
dq(7,'Công thức và ví dụ giá mưa','Ví dụ 5 km, 4 kg: giá bình thường và trời mưa là bao nhiêu?',
 'Dùng cấu hình release VND trong source để minh họa: base 20.000 gồm 3 km/3 kg; km thêm 4.000, kg thêm 2.500. Subtotal = 20.000 + 2×4.000 + 1×2.500 = 30.500 đồng. Giờ thường: NORMAL 30.500; LIGHT_RAIN 33.550; RAIN 36.600 đồng. Giờ cao điểm ×1,2 và RAIN ×1,2: 43.920 đồng.',
 'Đọc delivery-pricing.php để đối chiếu các số; đọc policy active trong DB khi giải thích một đơn thật. Các con số trên không chứng minh production đang dùng đúng bản release này nếu Admin đã tạo/kích hoạt policy khác.',
 'Giữ tuyến đúng 5 km, cân nặng 4 kg và cùng currency để kiểm. Nếu route API cho 5,137 km thì không lấy ví dụ tròn 5 km để nói tổng thật bị sai.',
 'priceconfig price quote','Phụ thu mưa ở giờ thường trong ví dụ là bao nhiêu? → 36.600−30.500=6.100 đồng; trong giờ cao điểm phải so với subtotal×time của chính khung giờ đó.')
dq(7,'Công thức và ví dụ giá mưa','Vừa lấy quote lúc trời khô, sau đó mưa thì giá có nhảy ngay trên màn hình không?',
 'Không nên khẳng định có cập nhật liên tục: hệ số được lấy lúc backend tạo quote. Nếu chưa chốt đơn, lấy báo giá mới để phản ánh quan sát thời tiết mới. Quote hiện có TTL 5 phút; TTL không phải cam kết cứ đổi thời tiết là browser tự gọi lại ngay.',
 'create() gọi provider với now, lưu snapshot rồi INSERT order_quotes expires_at +5 minutes. orders.php nhận quote_id; CustomerOrderService kiểm hạn và dùng snapshot hợp lệ. Không thấy cơ chế sửa mọi quote đã phát chỉ vì một lần quan sát mưa mới.',
 'Tạo quote A ở NORMAL; đổi provider sang RAIN; lấy quote B và so. Tạo đơn từ quote A còn hợp lệ để giải thích vì sao giữ giá A; quote hết hạn phải lấy lại theo điều kiện service.',
 'quote customer orders','Câu trả lời ngắn: “Có cập nhật khi tính lại báo giá; không tự đổi giá đã chốt hoặc phát lại tiền của đơn cũ.”')
dq(7,'Công thức và ví dụ giá mưa','Đơn đã tạo/đã trả tiền rồi mới mưa thì Customer có bị thu thêm không?',
 'Theo luồng hiện tại, không tự tính lại tổng cước đơn cũ bằng thời tiết mới. Đơn giữ pricing_snapshot và total_charge_minor đã chốt; payment kiểm đúng amount/currency của căn cứ thanh toán đó. Nếu muốn điều chỉnh sau tạo đơn cần nghiệp vụ riêng được thiết kế, không sửa thẳng số tiền.',
 'CustomerOrderService tạo đơn từ quote; OrderQuoteService snapshot chứa context, weather_band_id, weather_multiplier, total. PaymentService kiểm full amount. Phân biệt báo giá mới của đơn mới với thu lại tiền của đơn đang giao.',
 'Tạo đơn lúc NORMAL rồi lấy thời tiết RAIN ở màn dashboard; đơn và payment cũ phải giữ cước đã chốt. Admin đổi weather policy cũng không viết lại lịch sử đơn này.',
 'customer quote payment','Shipper có thể tự báo khách chuyển thêm 20% vì vừa mưa không? → Không có căn cứ từ cơ chế tự động này; phí áp dụng phải theo đơn/policy đã chốt và quy trình hỗ trợ.')

dq(7,'Admin chỉnh hệ số và các giới hạn','Admin muốn đổi phí mưa từ +20% thành +30% thì chỉnh ở đâu?',
 'Thay multiplier của weather band RAIN trong một policy giá mới, ví dụ 1,3000, rồi kích hoạt policy đủ điều kiện. Không sửa hàm phân loại mã mưa để biểu diễn thay đổi phần trăm. Open-Meteo cung cấp hiện tượng; Admin/SOMI quyết chính sách giá.',
 'admin/policies.php action PRICING gọi AdminPolicyService::createPricing, nhận weather_bands [{condition,label,multiplier},...]. Bản mới inactive; action ACTIVATE_PRICING gọi activate. Cần pricing.manage, đầy đủ cấu hình time/distance/weight/weather và audit; không chỉ gửi mỗi trường RAIN nếu contract yêu cầu policy đầy đủ.',
 'Tạo bản ×1,3 chưa active: quote còn dùng bản cũ. Activate đúng currency: quote mới dùng bản mới. Kiểm quote/đơn cũ giữ snapshot và tài khoản thiếu quyền không đổi policy được.',
 'adminpolicy p1 quote','Tại sao tạo phiên bản mới thay vì UPDATE một dòng đang dùng? → Giữ hiệu lực, audit và căn cứ giải thích lịch sử.')
dq(7,'Admin chỉnh hệ số và các giới hạn','Hệ số mưa ở file config hay database mới quyết giá thật?',
 'Luồng OrderQuoteService đọc pricing_policies và weather_price_bands trong DB của policy active đúng currency/thời gian hiệu lực. delivery-pricing.php là cấu hình release/giới hạn dùng ở những nơi được chỉ rõ; không có nghĩa sửa mảng weather trong file là lập tức đổi mọi bản policy đã lưu.',
 'DistanceWeightPricingRelease dùng cấu hình để tạo dữ liệu policy theo release; OrderQuoteService truy vấn DB khi quote. Khi debug giá, so pricing_policy_id/version và weather_band_id trong snapshot với DB, rồi mới xem nguồn seed/release.',
 'Cho DB policy có multiplier khác config file và lấy quote trong fixture: giải thích nguồn có hiệu lực. Không sửa production chỉ để chứng minh; dùng môi trường test có kiểm soát.',
 'quote pricerelease priceconfig','Nếu UI hiện bảng giá ×1,2 nhưng DB policy ×1,3? → Là lỗi đồng bộ thông tin hiển thị cần kiểm tra, không kết luận backend tự đọc cùng file với trang public.')
dq(7,'Admin chỉnh hệ số và các giới hạn','Chọn hẹn giờ lấy hàng ngày mai thì thời tiết tính theo dự báo ngày mai chưa?',
 'Trong source đang đọc, quote gọi provider với now và Open-Meteo lấy current tại pickup. Không được nói hệ thống đã lấy forecast đúng giờ hẹn chỉ vì có tính năng scheduled pickup. Thời tiết dùng tính quote và lịch dispatch là hai dữ liệu riêng.',
 'OrderQuoteService lưu schedule nhưng gọi provider->resolve(pickup,delivery,now); time band cũng chọn theo now ở code này. OrderSchedule kiểm lịch/dispatch_at. Muốn giá theo thời tiết hoặc khung giờ tương lai cần bổ sung quy tắc/nguồn dữ liệu và test, không chỉ đổi nhãn UI.',
 'Cố định now và cùng tọa độ; tạo quote giao ngay và quote hẹn ngày mai, đối chiếu context.observed_at và hệ số. Không dùng một ảnh chọn lịch để khẳng định dự báo thời tiết đã áp dụng.',
 'quote weather schedule','Vậy trả lời câu “giao ngay có tính mưa không” thế nào? → Có tại lúc lấy quote; câu đó không đồng nghĩa hệ thống đã định giá dự báo mọi lịch tương lai.')
dq(7,'Admin chỉnh hệ số và các giới hạn','Mưa ở điểm giao nhưng điểm lấy không mưa, hoặc gió mạnh/nhiệt độ cao thì có phụ thu riêng không?',
 'Adapter báo giá hiện lấy thời tiết tại điểm pickup. Đọc được temperature/wind/precipitation không có nghĩa mọi trường đã có rule tăng phí. Cơ chế hiện tại ánh xạ weather_code thành nhóm và hệ số; chưa thấy tính mức mưa lớn nhất dọc cả tuyến hoặc threshold gió/nhiệt để phụ thu riêng trong code này.',
 'GeoapifyMeteoPricingProvider::resolve truyền pickup vào current(). OpenMeteoWeatherService trả nhiều chỉ số để hiển thị, condition() quyết nhóm. OrderQuoteService chọn một weather band. Phân biệt tính năng đã triển khai với đề xuất lấy mẫu nhiều điểm/tích hợp cảnh báo an toàn chi tiết hơn.',
 'Giả lập pickup NORMAL/dropoff RAIN để kiểm nguồn thực được gọi. Với cùng weather_code nhưng tăng wind_kmh, không tự kỳ vọng tổng đổi nếu chưa có policy/nhánh xử lý riêng.',
 'geo weather quote','Câu đáp bảo vệ: “Bản hiện tại tính tại điểm lấy theo mã thời tiết; đánh giá toàn tuyến và ngưỡng gió/nhiệt là hướng mở rộng, không nhận là đã có.”')
