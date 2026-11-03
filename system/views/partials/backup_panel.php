<section class="card max-w-2xl space-y-3 p-4" x-data="backupPanel()">
  <h2 class="font-semibold">สำรอง / ย้ายข้อมูล</h2>
  <div class="flex flex-wrap items-center gap-2">
    <a class="btn" href="<?= e(url('/admin/backup')) ?>"><?= icon('download', 'h-4 w-4') ?>ดาวน์โหลดข้อมูลทั้งหมด (.json.gz)</a>
    <span class="text-[12.5px] text-muted">เก็บไฟล์ไว้เป็นสำเนาสำรอง รวมรูปภาพทั้งหมด</span>
  </div>
  <div class="rounded-md border border-amber-200 bg-amber-50 p-3 text-[13px] text-amber-900">
    <div class="font-semibold">นำเข้าข้อมูลจากระบบเดิม / ไฟล์สำรอง</div>
    <p class="mt-1">ใช้ไฟล์ที่ส่งออกจากระบบเดิม (Render) หรือไฟล์สำรองของระบบนี้ <b>ข้อมูลปัจจุบันทั้งหมดจะถูกแทนที่</b> ด้วยข้อมูลในไฟล์ (รวมบัญชีผู้ใช้และรหัสผ่าน)</p>
    <div class="mt-2 flex flex-wrap items-center gap-2">
      <label class="btn btn-sm cursor-pointer bg-white"><?= icon('upload', 'h-4 w-4') ?><span x-text="file ? file.name : 'เลือกไฟล์ .json.gz'"></span><input type="file" class="hidden" accept=".gz,.json,application/gzip,application/json" @change="file = $event.target.files[0] || null"></label>
      <button type="button" class="btn btn-sm btn-danger bg-white" :disabled="!file || busy" @click="run()" x-text="busy ? 'กำลังนำเข้า...' : 'นำเข้าและแทนที่ข้อมูล'"></button>
    </div>
    <p class="mt-2 whitespace-pre-line text-[12.5px]" x-show="result" x-text="result"></p>
  </div>
</section>
