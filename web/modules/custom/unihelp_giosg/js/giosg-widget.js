/**
 * @file
 * Giosg chat widget integration script.
 *
 * This script loads and initializes the Giosg chat widget on the page.
 * The widget provides live chat functionality for site visitors.
 */

((w, t, f) => {
  const s = 'script';
  const o = '_giosg';
  const h = 'https://service.giosg.com';
  const [n] = t.getElementsByTagName(s);
  const e = t.createElement(s);
  e.async = 1;
  e.src = `${h}/live2/${f}`;
  w[o] =
    w[o] ||
    ((...args) => {
      (w[o]._e = w[o]._e || []).push(args);
    });
  w[o]._c = f;
  w[o]._h = h;
  n.parentNode.insertBefore(e, n);
})(window, document, 'b624b636-40b7-11e9-8d7e-0242ac110012');
