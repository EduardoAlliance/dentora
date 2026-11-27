module.exports = new Proxy({}, {
  get: (_, url) => "@font-face { font-family: '" + (url.includes("Inter") ? "Inter" : "Geist Mono") + "'; font-style: normal; font-weight: 100 900; src: local('Arial'); }",
});
