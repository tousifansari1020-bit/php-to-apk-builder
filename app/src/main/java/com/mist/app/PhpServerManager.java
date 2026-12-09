package com.mist.app;

import android.content.Context;
import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;

/**
 * Embedded Local PHP Server Scaffold.
 * To run PHP completely offline, place a compiled ARM64 PHP CLI binary named "libphp.so"
 * inside app/src/main/jniLibs/arm64-v8a/libphp.so. Android will extract it to nativeLibraryDir.
 */
public class PhpServerManager {
    private final Context context;
    private Process phpProcess;

    public PhpServerManager(Context context) {
        this.context = context;
    }

    public boolean startServer() {
        try {
            File wwwDir = new File(context.getFilesDir(), "www");
            if (!wwwDir.exists()) wwwDir.mkdirs();
            copyAssets("www", wwwDir);

            String phpBin = context.getApplicationInfo().nativeLibraryDir + "/libphp.so";
            File binFile = new File(phpBin);
            if (!binFile.exists()) {
                return false; // Falls back to pre-rendered assets/index.html
            }

            ProcessBuilder pb = new ProcessBuilder(phpBin, "-S", "127.0.0.1:8080", "-t", wwwDir.getAbsolutePath());
            pb.redirectErrorStream(true);
            phpProcess = pb.start();
            Thread.sleep(600);
            return true;
        } catch (Exception e) {
            return false;
        }
    }

    private void copyAssets(String assetDir, File targetDir) throws Exception {
        String[] list = context.getAssets().list(assetDir);
        if (list == null) return;
        for (String name : list) {
            try (InputStream in = context.getAssets().open(assetDir + "/" + name);
                 FileOutputStream out = new FileOutputStream(new File(targetDir, name))) {
                byte[] buf = new byte[4096];
                int len;
                while ((len = in.read(buf)) > 0) out.write(buf, 0, len);
            }
        }
    }

    public void stopServer() {
        if (phpProcess != null) {
            phpProcess.destroy();
            phpProcess = null;
        }
    }
}
