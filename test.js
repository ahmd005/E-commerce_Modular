import http from 'k6/http';

export const options = {
  vus: 50,           // 50 مستخدم وهمي يضربون التطبيق بنفس الوقت
  duration: '30s',   // لمدة 30 ثانية متواصلة
};

export default function () {
  http.get('http://127.0.0.1:8000/api/v1/products'); // نستخدم host.docker.internal لكي يصل للويندوز
}