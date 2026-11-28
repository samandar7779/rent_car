AVTOIJARA — PHP + MySQL (OpenServer)
====================================

Bu versiyada barcha ma'lumotlar ma'lumotlar bazasida saqlanadi va sahifalar
faqat bazadan o'qiydi. Eski .html fayllari statik namuna sifatida qoldi;
ishchi fayllar .php fayllaridir.

0. SHU KOMPYUTERDA ISHGA TUSHIRISH (tayyor havola)
--------------------------------------------------
Portativ PHP ishlatilmoqda: avtoijara.sqlite fayli bazasi bilan.
Server ishga tushirilgan: http://localhost:8000/index.php

Agar server to'xtab qolsa, yangidan ishga tushirish uchun:
  "C:\Users\Intel\AppData\Local\Temp\opencode\php83\php.exe" -S 127.0.0.1:8000 -t "C:\Users\Intel\Desktop\123456"

Bazani qayta yaratish: http://localhost:8000/setup.php
Kirish: admin/admin123, manager/manager123. Qolgan ma'lumotlar (foydalanuvchilar, mashinalar, bronlar) o'chirilgan — ularni panellardan qayta qo'shing.

1. ISHGA TUSHIRISH (OpenServer)
-------------------------------
- OpenServer panelida MySQL va Apache ni ishga tushiring.
- Papkani OpenServer/domains ichiga qo'ying, masalan:
  C:\OpenServer\domains\avtoijara
  yoki OpenServerda yangi domen yaratib, Document Root sifatida shu papkani
  ko'rsating.
- Brauzerda oching:  http://avtoijara/setup.php
  Bu skript avtoijara bazasini, 5 ta jadvalni va faqat admin/manager hisoblarini yaratadi.
- So'ngra oching:    http://avtoijara/index.php
- Xavfsizlik uchun setup.php ni o'chirib qo'yishingiz mumkin.

Agar MySQL root foydalanuvchisida parol bo'lsa, config.php dagi DB_PASS ni
o'zgartiring.

2. DEMO KIRISHLAR
-----------------
Admin:    admin   / admin123
Menejer:  manager / manager123
Foydalanuvchi: user.php sahifasida ro'yxatdan o'ting.

Mashina qo'shish: manager.php yoki admin.php da "Mashinalar" bo'limidan.
Rasm ixtiyoriy (JPG/PNG/WebP/GIF, 5 MB gacha), uploads/ papkaga saqlanadi
va katalog cardlarida ko'rsatiladi.

3. BAZA TUZILMASI (db.sql)
--------------------------
users      — foydalanuvchilar, rollar, parol hashlari, holat
cars       — mashinalar (model, yil, yoqilg'i, kunlik narx, holat)
bookings   — buyurtmalar/bronlar (mijoz, mashina, sana, summa, holat)
handovers  — mashinani topshirish/qaytarib olish yozuvlari
fines      — depozit va jarima yozuvlari

4. NIMA BAZADAN OLINADI?
------------------------
user.php    — katalog (cars), filtr, bron qilish (bookings), buyurtmalarim,
              profil (users), ro'yxatdan o'tish (users)
manager.php — buyurtmalar (bookings), tasdiqlash/rad etish, topshirish
              (handovers), jarima (fines), bugungi ko'rsatkichlar
admin.php   — statistika, mashinalar (cars), mashina qo'shish/o'chirish,
              foydalanuvchilar (users), rol va bloklash, oylik hisobot

5. ESLATMA
----------
Parollar bazada password_hash() bilan saqlanadi, password_verify() bilan
tekshiriladi. Barcha so'rovlar prepared statement bilan bajariladi.
Eski statik HTML/CSS fayllari o'chirilmadi, lekin tizim ularni ishlatmaydi.
