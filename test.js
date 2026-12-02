import http from 'k6/http';

export const options = {
  vus: 30,           // 10 مستخدمين
  duration: '3m',    // لمدة دقيقتين متواصلتين
};

export default function () {
  // ضرب المسار الذي يرجع 500
  http.get('http://localhost:8000/api/test-500');
}