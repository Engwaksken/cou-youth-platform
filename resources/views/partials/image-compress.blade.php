{{--
    Shrinks photos in the browser before upload, so big phone pictures pass the
    server's upload limit (PHP often allows only 2 MB) and upload faster on mobile data.

    Applies to every <input type="file"> that accepts images. Per input:
      data-no-compress     keep files exactly as chosen (logos, signatures, artwork)
      data-max-kb="1900"   target size in KB (default 1900)
      data-max-side="2400" longest side in pixels (default 2400)
    GIFs, SVGs, HEIC and non-images are left alone. The server compresses again if needed.
--}}
<script>
(function () {
    if (!window.HTMLCanvasElement || !window.DataTransfer || !window.createImageBitmap && !window.Image) return;

    var COMPRESSIBLE = /^image\/(jpeg|png|webp)$/;

    function acceptsImages(input) {
        var accept = (input.getAttribute('accept') || '').toLowerCase();
        return accept === '' ? false : /image\//.test(accept);
    }

    function loadImage(file) {
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return viaImg(file); });
        }
        return viaImg(file);
    }

    function viaImg(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('unreadable')); };
            img.src = url;
        });
    }

    function toBlob(canvas, type, quality) {
        return new Promise(function (resolve) { canvas.toBlob(resolve, type, quality); });
    }

    function hasAlpha(ctx, w, h) {
        try {
            var data = ctx.getImageData(0, 0, w, h).data;
            var step = Math.max(4, Math.floor(data.length / 4 / 40000) * 4);
            for (var i = 3; i < data.length; i += step) if (data[i] < 250) return true;
        } catch (e) {}
        return false;
    }

    async function compress(file, input) {
        var maxBytes = (parseInt(input.dataset.maxKb, 10) || 1900) * 1024;
        var maxSide = parseInt(input.dataset.maxSide, 10) || 2400;
        if (!COMPRESSIBLE.test(file.type)) return file;

        var image = await loadImage(file);
        var w = image.width, h = image.height;
        if (file.size <= maxBytes && Math.max(w, h) <= maxSide) return file;

        var accept = (input.getAttribute('accept') || '').toLowerCase();
        var webpOk = accept.indexOf('webp') !== -1 || accept.indexOf('image/*') !== -1;
        var side = Math.min(maxSide, Math.max(w, h));

        for (var attempt = 0; attempt < 6; attempt++) {
            var scale = side / Math.max(w, h);
            var canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(w * scale));
            canvas.height = Math.max(1, Math.round(h * scale));
            var ctx = canvas.getContext('2d');
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);

            var alpha = file.type !== 'image/jpeg' && hasAlpha(ctx, canvas.width, canvas.height);
            if (alpha && !webpOk) return file; // a JPEG would lose the transparency: let the server handle it
            if (!alpha) {
                // JPEG has no transparency: put the picture on white.
                ctx.globalCompositeOperation = 'destination-over';
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
            }
            var type = alpha ? 'image/webp' : 'image/jpeg';

            for (var q of [0.82, 0.72, 0.62]) {
                var blob = await toBlob(canvas, type, q);
                if (blob && blob.size <= maxBytes) {
                    var name = file.name.replace(/\.[^.]+$/, '') + (type === 'image/webp' ? '.webp' : '.jpg');
                    return new File([blob], name, { type: type, lastModified: Date.now() });
                }
            }
            if (side <= 800) break;
            side = Math.max(800, Math.round(side * 0.75));
        }
        return file;
    }

    function note(input, text) {
        var el = input.parentNode.querySelector('.img-compress-note');
        if (!el) {
            el = document.createElement('small');
            el.className = 'img-compress-note';
            el.style.cssText = 'display:block;margin-top:4px;font-size:.78rem;color:#667085';
            input.insertAdjacentElement('afterend', el);
        }
        el.textContent = text;
    }

    function kb(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    var busy = new WeakMap();

    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.files || !input.files.length) return;
        if (input.hasAttribute('data-no-compress') || !acceptsImages(input) || input.dataset.compressing === '1') return;

        var files = Array.prototype.slice.call(input.files);
        if (!files.some(function (f) { return COMPRESSIBLE.test(f.type); })) return;

        input.dataset.compressing = '1';
        note(input, 'Preparing photo…');
        var job = Promise.all(files.map(function (f) { return compress(f, input).catch(function () { return f; }); }))
            .then(function (out) {
                var before = files.reduce(function (s, f) { return s + f.size; }, 0);
                var after = out.reduce(function (s, f) { return s + f.size; }, 0);
                if (after < before) {
                    var dt = new DataTransfer();
                    out.forEach(function (f) { dt.items.add(f); });
                    input.files = dt.files;
                    note(input, 'Photo compressed for upload: ' + kb(before) + ' → ' + kb(after));
                } else {
                    note(input, '');
                }
            })
            .finally(function () { delete input.dataset.compressing; busy.delete(input); });
        busy.set(input, job);
    }, true);

    // Wait for any photo still being compressed before the form is sent.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var pending = Array.prototype.slice.call(form.querySelectorAll('input[type=file]'))
            .map(function (i) { return busy.get(i); }).filter(Boolean);
        if (!pending.length) return;
        event.preventDefault();
        Promise.all(pending).then(function () {
            if (form.requestSubmit) form.requestSubmit(event.submitter || undefined); else form.submit();
        });
    }, true);
})();
</script>
