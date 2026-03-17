<?php
// إعدادات عامة
const PRODUCT_NAME   = 'الاستراحه';              // اسم منتج/موقع (اختياري للتحقق)
const LICENSE_FILE   = __DIR__ . '/license.dat'; // مكان تخزين الترخيص
const REQUEST_CODE_FILE = __DIR__ . '/request_code.dat'; // مكان حفظ كود الطلب المستخدم عند التفعيل

// سر مشترك للتوقيع (غَيّره لقيمة عشوائية طويلة جدًا، 64+ حرف)
// لا تشاركه مع أحد، ويجب أن يتطابق مع السر داخل برنامج VB.NET
const SECRET_KEY     = 'ac5b79734da7c19ce772a103bc670f9c56d285483820d5006bdf39aea98ebcbd2c1a5f284a92c5c1f1375687569d646baa993311da0dac037e3b2e9592b16904';

// ملح إضافي لتوليد "كود الطلب"
const SALT           = '33a4b38c5ba37b850f9f35039369136e81bb7de8cfbefc2e7cf89bcfe3b22711';

// هل تربط الترخيص بالدومين (اختياري)
const BIND_TO_DOMAIN = false;
