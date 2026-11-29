import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';

const app1Requests = new Counter('served_by_app1');
const app2Requests = new Counter('served_by_app2');
const app3Requests = new Counter('served_by_app3');
const otherRequests = new Counter('served_by_other');

export const options = {
  vus: 50,
  iterations: 500,
};

export default function () {
  const res = http.get('http://127.0.0.1:8000/api/v2/products');

  const ok = check(res, {
    'status is 200': (r) => r.status === 200,
    'has instance header': (r) => r.headers['X-Served-By'] !== undefined,
  });

  if (ok) {
    const instance = (res.headers['X-Served-By'] || '').trim();
    if (instance === 'app1') {
      app1Requests.add(1);
    } else if (instance === 'app2') {
      app2Requests.add(1);
    } else if (instance === 'app3') {
      app3Requests.add(1);
    } else {
      otherRequests.add(1);
    }
  }

  sleep(0.1);
}

export function handleSummary(data) {
  const m = data.metrics;
  const c1 = m.served_by_app1?.values?.count ?? 0;
  const c2 = m.served_by_app2?.values?.count ?? 0;
  const c3 = m.served_by_app3?.values?.count ?? 0;
  const cOther = m.served_by_other?.values?.count ?? 0;
  const total = c1 + c2 + c3 + cOther;

  const pct = (n) => (total > 0 ? ((n / total) * 100).toFixed(1) : '0.0');

  const summaryText = `
=== توزيع الطلبات على النسخ (X-Served-By) ===
app1  : ${c1} طلب (${pct(c1)}%)
app2  : ${c2} طلب (${pct(c2)}%)
app3  : ${c3} طلب (${pct(c3)}%)
other : ${cOther} طلب (${pct(cOther)}%)
المجموع الناجح: ${total} من أصل 500
==============================================
`;

  return {
    stdout: summaryText,
  };
}