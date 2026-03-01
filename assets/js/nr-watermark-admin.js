(function () {
    function onReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    onReady(function () {
        var chooseButton = document.getElementById('nr-watermark-choose');
        var clearButton = document.getElementById('nr-watermark-clear');
        var input = document.getElementById('nr-watermark-image-id');
        var preview = document.getElementById('nr-watermark-preview');

        if (!chooseButton || !input || !preview || typeof wp === 'undefined' || !wp.media) {
            return;
        }

        var frame = null;

        function renderPreview(url) {
            preview.innerHTML = '';
            if (!url) {
                return;
            }
            var img = document.createElement('img');
            img.src = url;
            img.alt = '';
            preview.appendChild(img);
        }

        chooseButton.addEventListener('click', function (event) {
            event.preventDefault();

            if (!frame) {
                frame = wp.media({
                    title: (window.nrWatermarkSettings && window.nrWatermarkSettings.choose) || chooseButton.textContent,
                    button: {
                        text: (window.nrWatermarkSettings && window.nrWatermarkSettings.update) || chooseButton.textContent,
                    },
                    multiple: false,
                    library: {
                        type: ['image/png', 'image/jpeg', 'image/webp'],
                    },
                });

                frame.on('select', function () {
                    var selection = frame.state().get('selection').first();
                    if (!selection) {
                        return;
                    }
                    var id = selection.get('id');
                    var url = selection.get('url');
                    input.value = id || '';
                    renderPreview(url);
                });
            }

            frame.open();
        });

        if (clearButton) {
            clearButton.addEventListener('click', function (event) {
                event.preventDefault();
                input.value = '';
                renderPreview('');
            });
        }
    });
})();
