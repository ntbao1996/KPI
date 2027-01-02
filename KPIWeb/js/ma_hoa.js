// Mã hóa tham số trên địa chỉ trang, cùng cách với app/ma_hoa.php (ChaCha20-Poly1305).
// Viết tay vì crypto.subtle của trình duyệt chỉ chạy trên https và phải chờ.
// Ai mở trang cũng đọc được khóa, nên đây chỉ là che và chống sửa tay; quyền xem dữ liệu vẫn do KPIApi kiểm tra.
const [maHoa, giaiMa] = (() => {
  const fromBase64 = (text) => Uint8Array.from(atob(text), (c) => c.charCodeAt(0));
  const key = new DataView(fromBase64(document.querySelector('meta[name="url-key"]').content).buffer);
  const rotate = (x, n) => (x << n) | (x >>> (32 - n));

  /** Một khối 64 byte của ChaCha20. */
  function block(counter, nonce) {
    const start = new Uint32Array([0x61707865, 0x3320646e, 0x79622d32, 0x6b206574, ...Array.from({ length: 8 }, (_, i) => key.getUint32(i * 4, true)), counter, ...[0, 4, 8].map((i) => nonce.getUint32(i, true))]);
    const s = start.slice();
    const quarter = (a, b, c, d) => {
      s[a] += s[b]; s[d] = rotate(s[d] ^ s[a], 16);
      s[c] += s[d]; s[b] = rotate(s[b] ^ s[c], 12);
      s[a] += s[b]; s[d] = rotate(s[d] ^ s[a], 8);
      s[c] += s[d]; s[b] = rotate(s[b] ^ s[c], 7);
    };
    for (let i = 0; i < 10; i++) {
      quarter(0, 4, 8, 12); quarter(1, 5, 9, 13); quarter(2, 6, 10, 14); quarter(3, 7, 11, 15);
      quarter(0, 5, 10, 15); quarter(1, 6, 11, 12); quarter(2, 7, 8, 13); quarter(3, 4, 9, 14);
    }
    const out = new DataView(new ArrayBuffer(64));
    s.forEach((v, i) => out.setUint32(i * 4, v + start[i], true));
    return new Uint8Array(out.buffer);
  }

  function cipher(data, nonce) {
    const out = data.slice();
    for (let at = 0; at < data.length; at += 64) block(at / 64 + 1, nonce).forEach((b, i) => { if (at + i < out.length) out[at + i] ^= b; });
    return out;
  }

  /** Chữ số nguyên lớn từ các byte, byte thấp trước. */
  const number = (bytes) => bytes.reduceRight((n, b) => (n << 8n) | BigInt(b), 0n);

  /** Mã kiểm tra Poly1305, 16 byte. */
  function tagOf(data, nonce) {
    const once = [...block(0, nonce)];
    const r = number(once.slice(0, 16)) & 0x0ffffffc0ffffffc0ffffffc0fffffffn;
    const padded = [...data, ...Array((16 - (data.length % 16)) % 16).fill(0), ...Array(8).fill(0), ...new Uint8Array(new BigUint64Array([BigInt(data.length)]).buffer)];
    let sum = 0n;
    for (let i = 0; i < padded.length; i += 16) sum = ((sum + number([...padded.slice(i, i + 16), 1])) * r) % ((1n << 130n) - 5n);
    sum += number(once.slice(16, 32));
    return Uint8Array.from({ length: 16 }, (_, i) => Number((sum >> BigInt(8 * i)) & 255n));
  }

  return [
    /** Chữ thường thành chuỗi dùng được trong địa chỉ. */
    (text) => {
      const nonce = crypto.getRandomValues(new Uint8Array(12));
      const view = new DataView(nonce.buffer);
      const data = cipher(new TextEncoder().encode(text), view);
      return btoa(String.fromCharCode(...nonce, ...tagOf(data, view), ...data)).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
    },
    /** Ngược lại với maHoa; null khi chuỗi hỏng, bị sửa hoặc sai khóa. */
    (code) => {
      try {
        const raw = fromBase64(code.replaceAll('-', '+').replaceAll('_', '/'));
        if (raw.length < 29) return null;
        const view = new DataView(raw.slice(0, 12).buffer);
        const data = raw.slice(28);
        return tagOf(data, view).every((b, i) => b === raw[12 + i]) ? new TextDecoder().decode(cipher(data, view)) : null;
      } catch {
        return null;
      }
    },
  ];
})();
