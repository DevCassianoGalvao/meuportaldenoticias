/* Google Analytics 4, só quando o portal informou o ID. */
(function () {
    var s = document.currentScript;
    var id = s && s.dataset.id;
    if (!id) { return; }
    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    gtag('js', new Date());
    gtag('config', id);
})();
