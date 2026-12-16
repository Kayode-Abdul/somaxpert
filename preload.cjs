/**
 * Exposes a minimal print API so result printing can use Electron's
 * marginType: 'none' (no browser date/time/URL headers over letterhead).
 */
const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('somaDesktop', {
    printWithoutHeaders: (options) => ipcRenderer.invoke('print-without-headers', options || {}),
});
