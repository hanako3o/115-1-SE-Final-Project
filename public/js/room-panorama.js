const panoramaTarget = document.getElementById('panorama-viewer');
const panoramaStatus = document.getElementById('panorama-status');

if (window.pannellum) {
    const panoramaViewer = window.pannellum.viewer(panoramaTarget, {
        type: 'equirectangular',
        panorama: panoramaTarget.dataset.image,
        autoLoad: true,
    });
    panoramaViewer.on('error', () => {
        panoramaStatus.textContent = '全景載入失敗，可以改開啟原始照片。';
    });
} else {
    panoramaTarget.hidden = true;
    panoramaStatus.textContent = '全景瀏覽器載入失敗，可以改開啟原始照片。';
}
