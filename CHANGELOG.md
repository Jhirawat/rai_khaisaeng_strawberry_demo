# CHANGELOG - Rai Khaisaeng Strawberry Prototype v30

## 2026-12-25 - สั่งซื้อหน้าเดียวจบ

- `/member/checkout` เลือกสินค้า จำนวน ที่อยู่ วิธีจ่าย และแนบสลิปได้ในหน้าเดียว เปิดได้แม้ตะกร้าว่าง ลิงก์ตะกร้าเดิมยังใช้ได้
- ยอด ค่าส่ง และ QR มาจาก server ทุกครั้งที่เปลี่ยนจำนวนหรือจังหวัด ระหว่างรอ QR เก่าถูกซ่อนและกดสั่งไม่ได้
- ราคาในตะกร้าตามราคาปัจจุบันของร้าน ถ้ารายการ ยอด หรือสต็อกเปลี่ยนก่อนกดสั่ง ลูกค้าต้องยืนยันยอดใหม่ก่อน
- กรอกผิดแล้วข้อมูลและสลิปยังอยู่ และเลื่อนไปช่องแรกที่ผิดพร้อมเหตุผล

## 2026-12-25 - ของสดต้องโอนก่อน

- แอดมินติ๊ก "ของสด" ที่หมวดสินค้า หมวดสตรอว์เบอร์รีสดเดิมถูกตั้งให้ตอน migrate จากนั้นระบบดูแค่ที่ติ๊ก ไม่ดูชื่อ
- ตะกร้ามีของสดแม้ชิ้นเดียวจะเก็บเงินปลายทางไม่ได้ ตรวจซ้ำบน server ถ้ายังไม่ตั้งบัญชีรับเงินจะบอกให้ติดต่อไร่แทน

## 2026-12-25 - VAT ปิดเป็นค่าเริ่มต้น

- เปิดได้เฉพาะ super_admin ที่ระบุว่าจดทะเบียน VAT และกรอกเลขผู้เสียภาษี 13 หลักถูกต้อง ปิดอยู่จะไม่มีคำว่า VAT หรือใบกำกับภาษีในหน้าสั่งซื้อ ออเดอร์ และใบเสร็จ
- แต่ละออเดอร์เก็บอัตรา VAT ตอนสั่ง (`orders.vat_rate`) ออเดอร์เก่าที่มียอด VAT ยังแสดงตามเดิม ราคาที่ลูกค้าจ่ายไม่เปลี่ยน

## 2026-12-25 - สั่งซื้อโดยไม่ต้องสมัคร

- ใส่ตะกร้า สั่งซื้อ และติดตามด้วยเลขออเดอร์ + เบอร์ได้โดยไม่มีบัญชี สมาชิกใช้ได้เหมือนเดิม ตะกร้าย้ายตามเมื่อล็อกอิน
- เปิดออเดอร์และใบเสร็จได้เฉพาะเครื่องที่สั่งหรือคนที่กรอกเลขและเบอร์ตรงกัน เลขผิดกับเบอร์ผิดได้คำตอบเดียวกัน
- จำกัดจำนวนออเดอร์และการเดาไว้ที่ `config/guest_orders.php` · เชื่อ IP จาก proxy ของ Railway (`trustProxies`) ต้องตรวจว่าได้ IP ลูกค้าจริงหลัง deploy
- migration ใหม่ทำให้ `orders.user_id` และ `carts.user_id` ว่างได้ ข้อมูลเดิมไม่เปลี่ยน สำรองฐานข้อมูลก่อนรัน
- ไฟล์ CSV กันชื่อที่ขึ้นต้นเหมือนสูตร

## 2026-12-25 - บัญชีรับเงินและผู้ติดต่อตั้งจากหน้าตั้งค่า

- เอาเลขบัญชี ชื่อบัญชี รูป QR และเบอร์ผู้ติดต่อออกจากโค้ด ข้อมูลเริ่มต้น migration และเอกสาร ค่าเริ่มต้นว่าง ค่าที่บันทึกไว้แล้วไม่ถูกทับ
- บัญชีรับเงินตั้งได้เฉพาะ super_admin และเก็บประวัติ (ใคร เมื่อไร ค่าเดิม ค่าใหม่) ในรายการเดียวกับการบันทึก
- QR พร้อมเพย์พร้อมยอดสร้างบนเซิร์ฟเวอร์เองตามมาตรฐาน Thai QR ด้วย `bacon/bacon-qr-code` วิธีจ่ายที่ยังไม่ตั้งค่าจะไม่แสดง และยังต้องมีคนตรวจสลิป
- **หลัง deploy ต้องกรอกบัญชีรับเงินก่อน** ไม่เช่นนั้นลูกค้าจะเห็นเฉพาะเก็บเงินปลายทาง

## 2026-09-25 - Commerce workflow integration fixes

- Rejected unpaid transfer/QR orders now expire and return reserved stock exactly once.
- Payment approval owns the paid transition; generic order updates cannot bypass payment review or shipment settlement. Legacy unpaid transfers, missing payment records, inconsistent payment truth, and refunded COD cannot advance through fulfillment.
- Added an operator Shipping form and payment-page link. Preparing, dispatch, delivery, return, timestamps, and COD settlement execute atomically in the shared workflow service; packing retains shipment Preparing.
- Returned COD can be re-shipped and delivered with rejected payment recovering to approved; changed settlement outcomes retain actor activity, and repeated delivery preserves review/timestamps.
- Added bounded idempotent legacy COD reconciliation with conservative eligibility and a documented forward-only data rollback policy.
- Centralized and documented existing fulfillment-based receipt issuance, including delivered COD and retries. See [workflow operations](docs/commerce-workflow-operations.md) for ownership, lock order, migration, and receipt policy.
- Integration verification uses guarded SQLite only; the retained MySQL schema was not accessed.

## v30.1 - Urgent Commerce Hardening
- รวมกติกาสถานะออเดอร์ไว้ที่ `OrderWorkflowService` และปฏิเสธการข้าม/ย้อนสถานะที่ไม่ถูกต้อง โดยมีสถานะ `confirmed` แยกออเดอร์เก็บเงินปลายทางออกจากออเดอร์โอนที่ยังไม่ชำระ
- เพิ่มคำสั่งและ Scheduler สำหรับหมดอายุออเดอร์โอน/QR ที่ค้างชำระ พร้อมล็อกข้อมูล คืนสต๊อก และบันทึกประวัติเพียงครั้งเดียวแม้เรียกซ้ำหรือประมวลผลบางรายการไม่สำเร็จ
- ทำให้การอนุมัติ/ปฏิเสธการชำระเงินและการเปลี่ยนสถานะออเดอร์เป็น Transaction เดียวกัน ส่วนยอด COD จะยืนยันหรือปฏิเสธจากผลการจัดส่งเท่านั้น
- เก็บสลิปใหม่ไว้ใน Private Storage และเปิดดูผ่าน Route ที่ตรวจสิทธิ์พนักงานเท่านั้น พร้อมคำสั่ง `payments:migrate-slips-private` สำหรับย้ายสลิปเดิมแบบตรวจ checksum, dry-run และรันซ้ำได้โดยไม่แตะไฟล์ตัวอย่าง
- ป้องกันการลบสมาชิกที่มีประวัติออเดอร์และหมวดหมู่ที่ยังมีสินค้า (รวมสินค้าที่ soft delete) พร้อมใช้ row lock ร่วมกับ Checkout เพื่อลดความเสี่ยงข้อมูลธุรกรรมสูญหาย
- ซ่อนบัญชีตัวอย่างนอก Local Environment และกำหนดให้การสร้างบัญชีรหัสผ่านที่ทราบล่วงหน้าต้องเปิด `ALLOW_DEMO_SEED` อย่างชัดเจน พร้อมปรับคู่มือ Local/Production, Backup และ Scheduler
- เพิ่มชุดทดสอบ PHPUnit แบบบังคับ SQLite `:memory:` ครอบคลุม lifecycle, expiry, stock idempotence, payment/COD, สิทธิ์สลิป, deletion guards, demo visibility และ database isolation; รอบตรวจสอบเต็มชุดล่าสุดผ่าน 123 tests / 705 assertions
- ตรวจ MySQL/HTTP จริงครบถ้วนบน Disposable Schema ชื่อ `rai_khaisaeng_hardening_smoke_20260920` เท่านั้น ครอบคลุมหน้าร้าน, Login, Cart, Checkout, Member/Admin Orders, Payment, Inventory, ลำดับสถานะออเดอร์ และใบเสร็จ HTML/PDF รวมทั้งตรวจ InnoDB lock contention ด้วยการเชื่อมต่ออิสระครบทั้งลำดับ Checkout ก่อนลบสมาชิกและลบสมาชิกก่อน Checkout
- แก้ Checkout ให้รองรับการไม่ส่งช่องข้อมูลใบกำกับภาษีที่เป็น Optional โดยอ่าน `customer_tax_address` แบบ null-safe พร้อม Regression Test สำหรับคำขอที่ไม่ส่งช่องภาษี
- หลัง Smoke Test ได้หยุด Process/ปิด Port ที่ใช้ชั่วคราว และลบ `.env`, สลิปส่วนตัวชั่วคราว และ Log เฉพาะงานแล้ว ส่วน Disposable Schema ถูกเก็บไว้โดยตั้งใจเพื่อเป็นหลักฐานและมีเฉพาะข้อมูล Demo/Synthetic ที่ผ่านการทดสอบแล้ว จึงต้องสร้างใหม่ก่อนใช้ Smoke แบบ Clean-room และห้ามใช้แทนฐานข้อมูล Development หรือ Production
- Pint ทั้ง Repository และไฟล์ Seeder ที่สร้างจากชุดที่อยู่ขนาดใหญ่ยังใช้เวลานานเกินกรอบตรวจสอบ; Scoped Pint ยืนยันว่า `routes` และ `tests` ผ่าน แต่ยังพบ style/line-ending debt เดิมใน `app`, `bootstrap`, `config`, migrations และ seeders ซึ่งควรแยกทำเป็นงาน formatting เพื่อลดความเสี่ยงจาก diff ขนาดใหญ่

## v30 - Storefront & Member Login Refresh
- ปรับหน้าแรกให้เป็นหน้าร้านสตรอว์เบอร์รีแบบพรีเมียม รองรับมือถือและเดสก์ท็อป
- ปรับหน้าล็อกอินและสมัครสมาชิก พร้อมปุ่ม Google, Facebook และ LINE
- เพิ่ม Design System กลางให้หน้าสินค้า สมาชิก และหลังบ้านเป็นภาพเดียวกัน พร้อม active navigation และ mobile polish
- ปรับหน้ารวมสินค้า/รายละเอียดสินค้า: สถานะสต๊อก, empty search, ป้องกันซื้อสินค้าหมด และปิด URL ของสินค้าที่หยุดขาย
- ปรับ Checkout ให้คำนวณ VAT ค่าส่ง และยอดชำระใหม่ทันทีเมื่อเปลี่ยนจังหวัด ป้องกันยอดบนหน้าจอไม่ตรงกับออเดอร์
- ปรับตะกร้า AJAX ให้แจ้ง error จริงเมื่อสต๊อกไม่พอ และเพิ่มหน้า confirmation/timeline/สรุปยอด/ที่อยู่ในรายละเอียดออเดอร์
- เพิ่ม pagination ประวัติคำสั่งซื้อ และแก้ responsive table ที่กระทบหน้าสมาชิกบนมือถือ
- เพิ่มความปลอดภัยหลังบ้าน: ตัด session บัญชีที่ถูกระงับ, ป้องกันแก้สิทธิ์ตนเอง, ใช้รหัสชั่วคราวแบบสุ่ม และห้ามเปิดออเดอร์ที่คืนสต๊อกแล้ว
- แก้ KPI สินค้าขายดีและยอดขายตามหมวดไม่ให้นับออเดอร์ยกเลิก
- ยกระดับ Inventory ให้กรอกจำนวนโดยตรงและบันทึกหลายรายการใน Transaction เดียว พร้อม Activity Log เมื่อแก้เกณฑ์แจ้งเตือน
- ปรับ Orders หลังบ้านให้บันทึกเฉพาะรายการที่เปลี่ยน ลดความเสี่ยงจากการแก้สถานะโดยไม่ตั้งใจ
- ถอดช่อง Product Variants/SEO ที่ยังไม่บันทึกจริงออก ป้องกันความเข้าใจผิดในหน้าแก้สินค้า
- ปรับ Company Settings ให้ตรวจลิงก์, ลบไฟล์ตั้งค่าเก่าเมื่ออัปโหลดใหม่ และแสดงตัวอย่างข้อมูล/รูปแบบสดก่อนบันทึก
- ปรับใบเสร็จให้ใช้ชื่อผู้มีอำนาจลงนามจาก Settings, รองรับมือถือ และติดป้ายเอกสารตัวอย่างเมื่อข้อมูลภาษียังไม่พร้อม
- ปรับ Users, Dashboard และรายละเอียดออเดอร์ให้ responsive และสื่อสถานะตามข้อมูลจริง
- แสดงสถานะปุ่ม Social Login ตามค่าที่ตั้งจริง ป้องกันผู้ใช้กดเข้าระบบที่ยังไม่ได้ใส่ Client ID/Secret
- เพิ่มความปลอดภัยของ Social Login ด้วย OAuth state, ตรวจสมาชิกที่ถูกระงับ และไม่อนุญาตบัญชีแอดมิน/พนักงานล็อกอินผ่าน Social Login
- เปลี่ยนเส้นทางหลังล็อกอินกลับไปยังหน้าที่สมาชิกตั้งใจเข้าก่อนหน้า เช่น ตะกร้าหรือชำระเงิน
- เพิ่ม Composer lock file เพื่อให้ทุกเครื่องติดตั้ง dependency รุ่นเดียวกัน
- เพิ่มคู่มือตั้งค่า Social Login ที่ `SOCIAL_LOGIN_SETUP_TH.md`

## v29 - Production Stable Release
- ยกระดับจาก v28 เป็น Production Stable สำหรับใช้งานจริง/ส่งงาน
- เพิ่ม Activity Log ให้ครอบคลุมมากขึ้น:
  - Login / Logout / Register / Social Login
  - เพิ่ม/แก้ไข/ลบหมวดหมู่
  - ปรับสต๊อกเดี่ยวและปรับสต๊อกหลายรายการ
  - ตั้งค่าข้อมูลร้านค้า / โลโก้ / Hero Image
  - ตั้งค่าธีม / Preset Theme / Reset Theme
- คง Activity Log เดิมจาก v28: สินค้า, โปรโมชั่น, ออเดอร์, การชำระเงิน
- คง Backup / Export CSV: สินค้า, ออเดอร์, สมาชิก, คลังสินค้า
- คง Social Login Status พร้อม Callback URL สำหรับ Google / Facebook / LINE
- คง Security Headers + Force HTTPS + Login Rate Limit
- คง Seed Protection: Production ไม่รัน DemoProductSeeder ถ้า `ALLOW_DEMO_SEED=false`
- คง Edge Case สำคัญ: ยกเลิกออเดอร์แล้วคืน Stock แค่ครั้งเดียว
- คง Promotion Editor: แก้รูปข้างโปรโมชั่น, หัวข้อ, รายละเอียด, ปุ่ม, ลิงก์
- คง UI Fixes: ปุ่ม/Badge/รายละเอียดไม่ติดขอบบน และ Mobile Admin ดีขึ้น

## คำสั่งหลัง Deploy
```bash
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

> หมายเหตุ: ถ้า `storage:link` ขึ้นว่า link already exists ถือว่าปกติ


## v29.1 Quick Production Fix
- ปรับปุ่มเพิ่ม/ลดจำนวนในหน้ารายละเอียดสินค้าให้ใช้รูปแบบเดียวกับหน้าตะกร้า (+ / −) และกดง่ายขึ้น
- ปรับแผนที่ Footer ให้ปักตำแหน่งพิกัด 18.854859, 98.561256 และลิงก์ Google Maps ใหม่
- แก้เบอร์ผู้ติดต่อ และเพิ่ม migration อัปเดตค่าบน Production
