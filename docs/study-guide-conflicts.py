"""Tình huống tranh chấp, sự cố nghiệp vụ và xung đột Git để luyện bảo vệ."""
groups.append('Tranh chấp & xử lý sự cố')
sources.update({
 'race':('Test nhận đơn đồng thời hủy: hai thứ tự thắng','tests/shipper_accept_race.php'),
 'openrace':('Test tranh chấp open dispatch','tests/open_dispatch_race.php'),
 'lifecycle':('OrderLifecycleService: lock/paymentConfirmed/event','app/Services/OrderLifecycleService.php'),
 'schedule':('OrderSchedule: dispatch_at và lịch lấy hàng','app/Services/OrderSchedule.php'),
 'cancelshipper':('ShipperCancellationService','app/Services/ShipperCancellationService.php'),
 'customerchat':('Customer communication: draft, retry, ticket, file','public/assets/js/customer/communication.js'),
 'gitdocs':('Git: git-merge','https://git-scm.com/docs/git-merge'),
 'gitconflict':('GitHub: giải quyết merge conflict bằng command line','https://docs.github.com/en/pull-requests/how-tos/merge-and-close-pull-requests/resolving-a-merge-conflict-using-the-command-line'),
})

def case(topic,title,owner,answer,sequence,test,refs,follow):
    dq(6,topic,title,owner+' — '+answer,sequence,test,refs,follow)
    qa[-1]['level']='Tình huống phản biện'

case('Nhận đơn đồng thời','Hai Shipper A và B cùng bấm nhận một đơn thì ai được nhận?',
 'Nhi chủ trì; Anh Thư/Minh Anh hiểu trạng thái đơn',
 'Chỉ một Shipper được có assignment ACTIVE cho đơn. Không quyết định theo thời gian bấm trên hai máy; kết quả phụ thuộc transaction được xử lý và commit hợp lệ ở DB. Người đến sau phải kiểm lại dữ liệu sau khóa, không dùng thông tin cũ trên màn hình.',
 '1) A/B đều đọc offer. 2) A khóa order bằng FOR UPDATE; B chờ. 3) A kiểm điều kiện, tạo assignment/delivery, đổi đơn SHIPPER_ASSIGNED và các offer khác LOST_RACE rồi commit. 4) B lấy được khóa, đọc offer/trạng thái mới và bị từ chối, thường 409 OFFER_LOST_RACE. Nếu A rollback thì B có thể tiếp tục. Mở OfferAcceptService::accept; unique index ux_order_single_active_assignment là lớp bảo vệ bổ sung.',
 'Chạy hai kết nối DB riêng và đồng bộ thời điểm tranh chấp; sau cùng đếm đúng một assignment ACTIVE, một offer ACCEPTED, đúng một delivery ứng với lần nhận. Bấm hai tab tuần tự chưa chứng minh đã thử race thật.',
 'accept openrace lockdocs','Câu đáp ngắn: “Nhóm khóa dòng đơn, kiểm lại điều kiện trong transaction và dùng unique constraint; người thua nhận xung đột thay vì nhận trùng.”')
case('Nhận đơn đồng thời','Một Shipper đồng thời nhận hai đơn khác nhau có nhận được cả hai không?',
 'Nhi',
 'Quy tắc hiện tại chặn có hai assignment ACTIVE cho cùng một Shipper. Chỉ khóa order chưa đủ vì hai request đang khóa hai đơn khác nhau; cần tuần tự hóa tài nguyên chung là hồ sơ Shipper.',
 'accept khóa order rồi khóa profile Shipper. Request thứ hai phải chờ profile, sau đó kiểm lại order_assignments và thấy người giao đã bận. Request thắng còn hủy các pending offer khác của chính Shipper. Đọc cả assertCanWork và nhánh ACTIVE_DELIVERY_EXISTS.',
 'Hai offer của hai order, cùng shipper_id, hai connection nhận đồng thời. Kiểm một thành công, một bị chặn; không có hai ACTIVE, không mất đơn của người khác.',
 'accept openrace','Nếu bỏ khóa profile và chỉ SELECT “không có assignment” thì sao? → Hai request có thể cùng đọc trạng thái rảnh trước khi cả hai insert.')
case('Nhận đơn đồng thời','Double click Accept hoặc mất mạng sau Accept thì có tạo hai assignment không?',
 'Nhi',
 'Retry cùng offer_id dùng nhánh đã ACCEPTED để trả kết quả cũ khi assignment còn ACTIVE. Nút disable chỉ giảm thao tác lặp ở UI; backend vẫn phải an toàn khi request gửi từ hai tab hoặc công cụ khác.',
 'accept kiểm offer ACCEPTED rồi gọi result(...,false); endpoint phân biệt 201 mới tạo và 200 kết quả cũ. result chỉ đọc assignment ACTIVE: nếu đơn đã kết thúc từ lâu, không hứa mọi retry đều 200. Hãy đọc trạng thái server khi có 409.',
 'Accept commit nhưng chặn response, gửi lại cùng offer_id và kiểm ID assignment không đổi. Sau complete thử lại: xử lý xung đột trạng thái, không dựng assignment mới.',
 'accept acceptapi','HTTP timeout có chứng minh transaction chưa commit không? → Không; client chưa biết kết quả nên cần retry đúng định danh hoặc đọc trạng thái.')
case('Nhận đơn đồng thời','Shipper vừa nhận đơn thì worker hết thời gian tìm người chạy: đơn có bị mất không?',
 'Nhi; Minh Anh hỗ trợ tra lịch sử',
 'Matching/nhận đơn phải đi qua trạng thái hiện tại dưới khóa order. Nếu nhận thắng thì worker thấy không còn SEARCHING_SHIPPER và bỏ qua. Nếu timeout đã được xử lý trước, accept không còn điều kiện nhận. Không nên để job cũ ghi đè SHIPPER_ASSIGNED.',
 'MatchingService::dispatch gọi OrderLifecycleService::lock, kiểm trạng thái trước searchExpired/noShipperFound. accept cũng khóa cùng order và kiểm searchExpired. Thời hạn tìm người của đơn khác với thời hạn từng offer: source hiện tại không đặt TTL riêng cho từng lời mời.',
 'Đưa thời điểm gần deadline trong DB test rồi chạy dispatch/accept ở hai transaction; chấp nhận các kết quả hợp lệ theo thứ tự khóa, không chấp nhận vừa ACTIVE vừa NO_SHIPPER_FOUND.',
 'matching accept openrace','Tại sao không chỉ ẩn offer khi đồng hồ frontend về 0? → Đồng hồ browser không phải rào bảo vệ DB.')

case('Nhận đơn và hủy đơn','Customer bấm hủy đúng lúc Shipper nhận: xử lý trường hợp nào thắng?',
 'Anh Thư + Nhi cùng trả lời; Minh Anh đối chiếu',
 'Cả cancel và accept khóa cùng dòng order, nên chỉ một thay đổi nghiệp vụ được chốt trước. Khi lấy được khóa, request còn lại phải đọc và kiểm lại. Không trả thành công cho cả hai nếu một kết quả là CANCELLED và kết quả kia là assignment ACTIVE.',
 'Nhánh A: cancel khóa trước → đơn CANCELLED, pending offers bị hủy → accept đến sau trả xung đột. Nhánh B: accept khóa trước → assignment ACTIVE, đơn SHIPPER_ASSIGNED → Customer cancel trả 409 ORDER_NOT_CANCELLABLE. Nếu request khóa trước rollback, request sau đánh giá dữ liệu chưa commit như bình thường.',
 'tests/shipper_accept_race.php kiểm cả accept thắng lẫn cancel thắng bằng connection riêng và thứ tự chờ kiểm soát. Kiểm final status, ACTIVE assignment, offer và event; không chỉ nhìn HTTP 200.',
 'customer accept race','Câu đáp ngắn: “Ai commit hợp lệ trước dưới khóa đơn sẽ quyết định; thao tác sau kiểm lại và bị chặn nếu trạng thái không còn cho phép.”')
case('Nhận đơn và hủy đơn','Khách đã mở popup hủy từ trước, Shipper nhận xong rồi khách mới xác nhận thì sao?',
 'Anh Thư',
 'Popup đang mở là dữ liệu cũ, không giữ quyền hủy vĩnh viễn. Cancel phải kiểm ownership và trạng thái lúc xử lý request. Nếu đã được phân công, trả lỗi và UI tải lại thay vì vẫn báo hủy thành công.',
 'CustomerOrderService::cancel gọi detail, khóa order, kiểm owner lại, canBeCancelledByCustomer và ACTIVE assignment. Chỉ sau đó mới UPDATE CANCELLED, hủy offer, ghi history/event và yêu cầu refund khi có tiền.',
 'Mở popup nhưng chưa gửi; cho Shipper nhận; gửi cancel. Kết quả không được xóa assignment hoặc tạo refund chỉ vì modal cũ đã bật.',
 'customer order race','Có cần bỏ kiểm backend vì UI đã ẩn nút sau refresh không? → Không; UI không bảo vệ được request cũ hoặc sửa tay.')
case('Nhận đơn và hủy đơn','Khách bấm hủy hai lần hoặc hai tab cùng hủy thì có hoàn tiền hai lần không?',
 'Anh Thư; Minh Anh nắm refund',
 'Cancel có nhánh trả lại đơn nếu đã CANCELLED. Việc tạo yêu cầu hoàn còn cần dedup theo nghiệp vụ/ledger, không chỉ dựa key của một nút. Trạng thái “đã hủy” không tự chứng minh tiền đã về.',
 'Sau khóa order, cancel kiểm CANCELLED và trả detail sớm. Sự kiện OrderCancelled/RefundRequested dùng source key ổn định; PaymentService đặt reservation theo payment/order và snapshot. Khi nói “chống hoàn hai lần”, phải chỉ cả lớp reservation/unique và bước reconcile.',
 'Hai connection cancel cùng đơn đã PAID; kiểm một lần thay đổi lịch sử theo nghiệp vụ, một refund reservation hợp lệ, không chi hai lần dù client đổi key.',
 'customer payment p1','Khác Idempotency-Key có cho phép hoàn lại cùng một payment vô hạn không? → Không, giới hạn nghiệp vụ và ledger vẫn phải giữ.')
case('Nhận đơn và hủy đơn','Shipper hủy sau lấy hàng thì có cho Shipper khác nhận ngay không?',
 'Nhi + Minh Anh',
 'Không suy từ hủy trước pickup sang sau pickup. Sau lấy hàng phải biết ai đang giữ kiện hàng và đi qua quy trình dừng/hoàn, Admin xác minh theo trường hợp. Assignment còn ACTIVE trong nhánh RETURNING đến khi trả hàng đủ điều kiện.',
 'ShipperCancellationService và policy release phân biệt trước/sau lấy hàng. Lỗi khách quan hoặc dừng sau pickup tạo yêu cầu chờ, Admin duyệt; DeliveryReturnService quản lý ảnh và xác nhận hai bên. Không update status SEARCHING_SHIPPER thủ công khi kiện còn do Shipper cũ giữ.',
 'PICKED_UP/IN_DELIVERY rồi yêu cầu dừng; kiểm chưa tự trừ điểm theo lời khai, chưa rematch tùy ý, ảnh trả và Customer xác nhận đúng trình tự.',
 'cancelshipper policy return','Nếu lỗi Shipper đã được xác minh sau pickup thì ai quyết mức trừ? → Backend theo policy và bằng chứng Admin, không nhận số điểm từ client.')

case('Thanh toán và hoàn tiền','Khách hủy trước, vài giây sau SePay mới báo trả tiền thành công thì sao?',
 'Anh Thư + Minh Anh',
 'Ghi nhận giao dịch thật nhưng giữ đơn CANCELLED; không mở matching lại. Hệ thống tạo yêu cầu hoàn theo căn cứ thanh toán và phí snapshot. Hoàn thực tế vẫn theo quy trình thủ công/đối soát hiện hành.',
 'PaymentService::applyVerified khóa order trước payment, xác thực amount/currency/reference; OrderLifecycleService::paymentConfirmed thấy CANCELLED thì phát RefundRequested bằng key ổn định và trả CANCELLED. Đây là lý do callback không được gọi UPDATE order=SEARCHING_SHIPPER vô điều kiện.',
 'Cancel đơn chưa PAID rồi áp event đã xác thực trong DB fixture; kiểm payment, đơn vẫn hủy, không có assignment và refund request đúng một lần.',
 'payment lifecycle p1','Nếu payment callback đến trước cancel thì sao? → Cancel xử lý đơn đã thanh toán và tạo refund theo điều kiện; hai thứ tự đều phải bảo toàn tiền/trạng thái.')
case('Thanh toán và hoàn tiền','SePay gửi cùng IPN nhiều lần hoặc đối soát trùng IPN thì xử lý sao?',
 'Anh Thư + Minh Anh',
 'Nhận lặp là tình huống bình thường của hệ thống có retry. Receipt/ledger/event phải giúp tác động nghiệp vụ có hiệu lực một lần, dù delivery của thông báo có thể nhiều lần. Không tuyên bố mạng đảm bảo exactly-once.',
 'applyVerified tạo canonical payload và hash; receipt cùng provider/external_id, cùng hash trả duplicate. Cùng external_id nhưng dữ liệu thay đổi trả CALLBACK_CONFLICT. Còn phải có dedup/unique ở transaction ledger và event cho các đường xác nhận khác.',
 'Áp cùng callback hai lần; sau đó thay amount dưới cùng event_id; thử callback và reconcile cùng giao dịch. Không tăng tiền hoặc mở matching hai lần.',
 'payment sepay p1','Idempotency có bỏ qua kiểm chữ ký/secret không? → Không. Xác thực provider thực hiện trước khi áp dữ liệu.')
case('Thanh toán và hoàn tiền','Browser báo checkout thành công nhưng đơn vẫn chờ trả tiền, xử lý thế nào?',
 'Anh Thư; Minh Anh tra cứu',
 'Không lấy redirect làm chứng cứ PAID. Có thể IPN chưa tới, sai cấu hình hoặc xử lý chưa hoàn tất; cần đọc trạng thái payment và đối soát provider. Không yêu cầu khách trả thêm lần nữa khi chưa xác minh giao dịch cũ.',
 'Kiểm invoice/môi trường, amount/currency, IPN authentication, HTTP phản hồi, payment_receipts/ledger và event. Dùng chức năng reconcile được cấp quyền. Chỉ nêu nguyên nhân đã có bằng chứng, không nói chắc worker lỗi từ một ảnh.',
 'Làm chậm IPN hoặc giả lập mất response trong fixture; UI phải giữ trạng thái chờ xác minh. Nghiệm thu tiền thật cần giao dịch/provider thực, test fixture không thay thế.',
 'sepay payment p1','Nếu provider PAID nhưng DB chưa có receipt? → Điều tra/đối soát qua luồng có xác thực, không tự sửa PAID trong DB.')
case('Thanh toán và hoàn tiền','Hai Admin cùng đối soát một refund hoặc payout thì có chi hai lần không?',
 'Minh Anh',
 'Phải khóa bản ghi và kiểm trạng thái, số tiền, currency, tham chiếu duy nhất trước khi chốt. Luồng hiện tại ghi nhận khoản chuyển đã thực hiện, không tự gọi ngân hàng chi thêm chỉ vì hai Admin cùng bấm. Sai khác dữ liệu phải bị từ chối.',
 'Refund và payout là hai ledger khác nhau. Đọc PaymentService và ShipperFinanceService: lock order/payment/refund hoặc earning/payout theo thứ tự, reservation unique và reference unique; SUCCEEDED không được retry như khoản chưa trả.',
 'Hai transaction reconcile cùng ID/ref; thay amount hoặc dùng reference đã có. Kiểm cuối cùng đúng một trạng thái thành công, audit có thể ghi các hành vi hợp lệ nhưng không nhân đôi khoản tiền.',
 'payment finance p1 p3','Vì sao khóa DB không ngăn hai người tự chuyển tiền trên ứng dụng ngân hàng ngoài SOMI? → Cần quy trình vận hành và đối chiếu; transaction nội bộ không bao phủ ngân hàng bên ngoài.')

case('Giao nhận và lỗi vận hành','Hai lần bấm hoàn tất giao có cộng điểm và thu nhập hai lần không?',
 'Nhi; Minh Anh kiểm tài chính',
 'Hoàn tất cần active assignment, IN_DELIVERY, arrived_at và ảnh. Lần đầu thay trạng thái cùng transaction; lần sau phải thấy trạng thái đã đổi và không chạy lại tác dụng phụ như một lần giao mới. Điểm/earning còn có source_key/unique để chống lặp.',
 'DeliveryCompletionService::delivered chuyển DELIVERED, đóng assignment rồi recovery/settleOrder. Finance accrue dùng ON CONFLICT(order_id). Nói rõ retry complete có thể trả INVALID_ORDER_STATE; idempotency nghiệp vụ không bắt buộc mọi lần đều HTTP 200.',
 'Gửi complete đồng thời hoặc gửi lại sau mất response; kiểm một earning, một lần điểm sự kiện tương ứng và không còn assignment ACTIVE.',
 'complete finance policy','Nếu lỗi sau khi UPDATE order nhưng trước khi ghi earning thì sao? → Nếu nằm cùng transaction chưa commit, rollback toàn bộ; worker là đường thử lại có điều kiện khi thiết kế cho phép.')
case('Giao nhận và lỗi vận hành','Customer và Shipper cùng xác nhận hoàn hàng thì ai là người chốt RETURNED?',
 'Anh Thư + Nhi',
 'Hệ thống chỉ chốt khi có đủ returned_at và customer_return_confirmed_at, cùng trạng thái hợp lệ dưới khóa. Customer không được xác nhận trước khi Shipper báo đã trả. Một phía bấm chưa đủ kích hoạt hoàn tất và các tác vụ tài chính.',
 'shipperReturned yêu cầu RETURN_PHOTO và ghi returned_at; customerConfirmed khóa order/delivery và chặn RETURN_NOT_HANDED_OVER nếu thiếu bước Shipper. finishIfBothConfirmed mới chuyển RETURNED, kết thúc assignment và phát OrderReturned.',
 'Khách bấm quá sớm, shipper bấm thiếu ảnh, retry hai phía và hai request gần đồng thời. Kiểm event/refund không chạy từ trạng thái chỉ có một xác nhận.',
 'return complete finance','Tại sao cần xác nhận của cả hai? → Bảo vệ việc bàn giao thực tế và tránh phát sinh hoàn tiền/bồi hoàn quá sớm.')
case('Giao nhận và lỗi vận hành','Admin duyệt yêu cầu dừng trong khi đơn vừa giao xong thì có đảo về RETURNING không?',
 'Minh Anh + Nhi',
 'Không được mặc định đảo trạng thái kết thúc theo yêu cầu cũ. Theo release policy, Admin đóng yêu cầu chờ không còn phù hợp bằng quyết định theo contract, lưu kết luận lỗi/bằng chứng và xét finance review cần thiết.',
 'Đọc SHIPPER-POLICY-WORKFLOWS và ShipperCancellationService. Phải khóa/đọc trạng thái hiện tại khi quyết định; thời điểm tạo yêu cầu PENDING không phải trạng thái được giữ cố định mãi.',
 'Tạo yêu cầu dừng PENDING; cho delivery complete trước Admin xử lý; sau đó xét request. Kiểm đơn vẫn DELIVERED, không tạo RETURNING muộn hoặc trả điểm/earning hai lần.',
 'policy cancelshipper complete','Có tự thu hồi payout đã chuyển nếu sau đó kết luận lỗi không? → Không khẳng định; release giữ audit/finance review và quy trình đối soát tiếp.')
case('Giao nhận và lỗi vận hành','Đã trả tiền và chọn giao ngay mà bên Shipper không thấy: kiểm theo thứ tự nào?',
 'Cả ba: Anh Thư kiểm đơn/tiền; Nhi kiểm eligibility; Minh Anh kiểm worker/log',
 'Đầu tiên xác minh payment PAID và order SEARCHING_SHIPPER; sau đó kiểm khác tài khoản, khác biệt demo/live, availability, KYC/giấy tờ/điểm, assignment đang bận, GPS mới và bán kính. Giao ngay không bỏ các điều kiện này.',
 'MatchingService::dispatch/candidates và dispatchNearby quyết định tạo offer; OfferService::pending chỉ trả lời mời PENDING đúng Shipper/đơn còn tìm trong thời hạn. Kiểm worker hoặc action refresh thực sự chạy; đừng chỉ reload UI rồi kết luận backend không tạo đơn.',
 'Chuẩn bị từng trường hợp loại trừ: chính chủ đơn, ngoài 5 km theo config hiện tại, GPS quá 600 giây, đã ACTIVE, demo khác live. Kiểm API/status/offer, không sửa tọa độ/PAID tùy ý trong production.',
 'matching offers accept p2','Đơn hẹn giờ thì có thêm gì? → Đọc dispatch_at từ OrderSchedule. Source sau merge dùng mốc trước giờ hẹn 15 phút; không dùng ghi chú 30 phút của bản cũ.')

case('Mạng, file và ticket','Gửi chat bị timeout nhưng server có thể đã lưu: bấm gửi lại có trùng không?',
 'Anh Thư; Nhi hiểu phía nhận',
 'Giữ bản nháp, client_key và các file_id đã upload của cùng thao tác. Retry cùng nội dung dùng key cũ để lấy lại kết quả. Thay nội dung thì tạo thao tác mới theo contract. Không xóa draft chỉ vì bắt đầu gửi.',
 'Customer communication giữ draft/key/uploaded; InteractionService::chat so key cùng sender và kiểm order/body/file list. Sau thành công mới reset. Lỗi mạng không chứng minh request chưa commit; backend mới quyết định kết quả.',
 'Cho backend fixture lưu rồi làm mất response; gửi lại cùng key và file list. Kiểm một message; thử đổi nội dung dưới key cũ phải xung đột. Chọn file chưa gửi được ghi nhãn riêng với file đã lưu.',
 'customerchat chat p3','Chống trùng ở JS có đủ nếu mở hai máy? → Không; unique/idempotency backend mới bảo vệ tất cả caller.')
case('Mạng, file và ticket','Tạo ticket thành công nhưng một file upload thất bại thì phải gửi lại cả ticket không?',
 'Anh Thư; Minh Anh kiểm đúng ticket',
 'Không tạo thêm ticket cho cùng lần gửi. Luồng UI hiện tại giữ ticket đã tạo và danh sách file đã xác nhận, báo trạng thái một phần và cho tiếp tục đính kèm trên đúng ticket đó. Không gọi cả quy trình là atomic giữa DB và object storage.',
 'Customer communication: creation lưu ticket_id, clientKey cho tạo yêu cầu, uploaded giữ ID file; retry tiếp phần còn thiếu và đọc lại storage.php?ticket_id để xác minh. Việc tạo ticket và upload file là các request riêng nên phải nêu rõ khả năng thành công một phần.',
 'Hai file: file đầu thành công, file sau 503. Bấm retry; kiểm chỉ một ticket, file đã thành công không gửi lại ở retry thông thường, file mới được gắn đúng ticket. Trường hợp mất xác nhận upload cần đối chiếu danh sách trước khi khẳng định không có bản trùng.',
 'customerchat storage p3','Vì sao ảnh xem trước không chứng minh Admin thấy file? → Chứng cứ là metadata đã lưu đúng ticket và quyền đọc, không phải chỉ có ảnh trên máy người gửi.')
case('Mạng, file và ticket','Đơn vừa hủy lúc đang upload/gửi chat thì sao?',
 'Anh Thư + Nhi',
 'Server kiểm trạng thái dưới khóa; nếu hủy đã chốt thì upload CHAT/gửi mới bị chặn. Nếu file draft upload trước nhưng message chưa gửi được, không tự coi file đó đã được chia sẻ cho phía bên kia. Có thể dùng ticket hỗ trợ cho đơn đã hủy theo quyền.',
 'PrivateStorageService::upload khóa order và chặn DELIVERED/RETURNED/CANCELLED. InteractionService::chat khóa order, kiểm CHAT_CLOSED; file CHAT chưa gắn message là draft, retention/cleanup xử lý theo contract. UI làm mới phải chuyển chat sang chỉ đọc.',
 'Upload trước khi hủy rồi gửi sau khi hủy; hủy trước upload; xem file draft từ peer/Admin. Kiểm không gửi được message mới và không lộ file chưa chia sẻ.',
 'storage chat customerchat p3','Có nên mở lại chat bằng cách bỏ check CLOSED để gửi chứng từ refund không? → Không; chuyển sang ticket Admin, đính kèm purpose TICKET đúng ticket.')
case('Mạng, file và ticket','Hai worker chạy đồng thời hoặc một worker chết giữa chừng thì xử lý thế nào?',
 'Minh Anh nắm vận hành; cả nhóm hiểu event',
 'Claim job cần khóa/lease, nhận diện lần claim và retry có kiểm soát; tác dụng phụ còn cần idempotency vì worker có thể chết sau khi provider đã nhận nhưng trước khi ghi kết quả. Không gọi “đúng một lần” chỉ vì có SKIP LOCKED.',
 'JobQueue và contract Person1 mô tả SKIP LOCKED, lease/fencing và backoff. Consumer có receipt riêng theo consumer/event; notification có dedup key, earning có unique. Hết lease cho phép thử lại nhưng không được ghi đè kết quả của worker claim mới.',
 'Hai worker claim cùng batch, worker A giữ quá lease rồi quay lại, crash sau provider accepted. Kiểm một tác động nghiệp vụ, retry bounded và không phát lại OTP hết hạn. Đây là thiết kế/fixture cần kiểm, không phải chứng minh provider production đã nghiệm thu.',
 'jobs p1 p3 finance','Tại sao notification, email, earning mỗi phần cần dedup riêng? → Một event có nhiều consumer; đánh processed toàn cục có thể khiến consumer khác bỏ mất việc.')

case('Xung đột Git và phối hợp nhóm','GitHub báo “Can’t automatically merge” thì code có hỏng không?',
 'Cả nhóm; người sửa nhánh xử lý',
 'Thông báo này nói Git không tự quyết định cách gộp các thay đổi chồng nhau; không tự chứng minh chương trình đang chạy bị lỗi. Cần xác định base/compare đúng và đọc file conflict để quyết định kết quả chung.',
 'Với PR base dev, compare MINH-ANH: kiểm working tree sạch, git fetch origin, đứng trên MINH-ANH rồi git merge origin/dev. git status liệt kê file conflict; mở marker để gộp. Nếu đang có thay đổi chưa lưu, commit hoặc bảo quản trước khi merge. Không dùng force-push như cách mặc định để giải quyết conflict.',
 'Ví dụ repo vừa gặp conflict en.js: nhánh Customer thêm Chat/Support, dev thêm lịch lấy hàng; cả hai chức năng cần nên giữ cả hai nhóm key. Chạy node --check và kiểm giao diện liên quan.',
 'gitdocs gitconflict own','Xung đột Git khác race condition thế nào? → Git conflict xảy ra lúc tích hợp mã; race xảy ra lúc nhiều thao tác runtime đụng dữ liệu chung.')
case('Xung đột Git và phối hợp nhóm','Có nên luôn bấm Accept Current hoặc Accept Incoming cho nhanh?',
 'Cả nhóm',
 'Không. Current/incoming chỉ mô tả phía của thao tác merge hiện tại, không cho biết bên nào đúng về nghiệp vụ. Có trường hợp cần giữ cả hai, có trường hợp phải viết lại một kết quả tổng hợp.',
 'Đọc phần HEAD, phần nhánh được merge và base nếu cần; gộp logic rồi xóa marker. File JSON/JS phải còn cú pháp hợp lệ, key không bị trùng ngoài ý muốn; API đổi contract cần kiểm cả caller. Chỉ xóa marker mà mất nửa tính năng vẫn là resolve sai.',
 'Ví dụ hai người cùng sửa nút chat: một thêm upload retry, một đổi ngôn ngữ. Kết quả phải có cả retry đúng và nhãn đúng; test từng luồng sau gộp thay vì chỉ thấy git status hết UU.',
 'gitdocs gitconflict own','Vì sao “Accept Both” cũng chưa đủ? → Ghép văn bản có thể tạo hai handler, khai báo trùng hoặc logic gọi hai lần.')
case('Xung đột Git và phối hợp nhóm','Sau khi sửa file conflict xong cần làm gì để PR cập nhật?',
 'Cả nhóm',
 'Kiểm diff/cú pháp/test, stage đúng file đã giải quyết, hoàn tất merge commit rồi push nhánh đang làm PR. PR theo dõi đầu nhánh compare nên sẽ cập nhật sau push; không cần tạo PR mới chỉ vì vừa resolve conflict.',
 'Luồng minh họa: git status → sửa file → git diff --check → kiểm tra phù hợp → git add <file> → git commit → git push origin MINH-ANH. Local hết conflict chưa đồng nghĩa GitHub đã nhận commit. Nếu dev tiếp tục có thay đổi mới, kiểm lại khả năng merge.',
 'So hash local HEAD và remote branch sau push; kiểm trang PR hết conflict và các checks chạy trên đầu commit mới. Merge thành công cũng chưa chứng minh đã deploy lên website.',
 'gitconflict gitdocs','Có nên force-push khi chỉ vừa merge origin/dev vào nhánh mình? → Thường không cần; merge commit thông thường được push bình thường nếu remote không có thay đổi mới cần tích hợp.')
case('Xung đột Git và phối hợp nhóm','Code đã merge nhưng web vẫn giao diện cũ hoặc bấm nút không chạy thì kiểm gì?',
 'Anh Thư/Nhi kiểm UI; Minh Anh kiểm môi trường',
 'Tách bốn trạng thái: code local, code đã push, code đã merge, code đã deploy. Kiểm bản phát hành và asset đang được trình duyệt nạp, lỗi Console/Network, phiên/quyền và API response. Không khẳng định cache là nguyên nhân duy nhất từ một ảnh.',
 'Repo có asset version theo file; xem URL/script thực tế và hash phát hành nếu có, rồi tái hiện đúng đường vào trang. Ví dụ test chat mở sẵn bằng ?id không thay test vào từ menu không id. Fixture phải nạp các script chung khi cần để bắt xung đột hành vi.',
 'Thử cả điều hướng menu và deep link, Việt/Anh, desktop/mobile, API 401/403/409/503 và tốc độ mạng chậm. Chỉ ghi các kiểm tra đã chạy; nếu chưa deploy thì nói rõ bản sửa mới ở local.',
 'customerchat readme own','Câu đáp ngắn: “Nhóm tái hiện đúng bước lỗi, kiểm phiên bản và request thực tế, sửa nguyên nhân rồi thêm test hồi quy cho đường thao tác đã bị bỏ sót.”')
