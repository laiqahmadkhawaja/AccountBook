package com.laiqahmadkhawaja.accountbook;

import android.Manifest;
import android.annotation.SuppressLint;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.ContentValues;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.content.res.AssetManager;
import android.graphics.Bitmap;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.pdf.PdfDocument;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.provider.Settings;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.JsResult;
import android.webkit.PermissionRequest;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.biometric.BiometricManager;
import androidx.biometric.BiometricPrompt;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;
import androidx.core.content.FileProvider;

import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.BufferedReader;
import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.InetSocketAddress;
import java.net.Socket;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Map;
import java.util.zip.ZipEntry;
import java.util.zip.ZipInputStream;

public class MainActivity extends AppCompatActivity {

    private static final int PORT = 18081;
    private static final int REQ_CAMERA = 1001;
    private static final long TRIAL_DURATION_MS = 3L * 24L * 60L * 60L * 1000L;
    private static final String LICENSE_SECRET = "AB_SECRET_2026_LAIQ";
    private static final String BASE_URL = "http://127.0.0.1:" + PORT + "/";
    private static final String OTA_VERSION_URL = "https://github.com/laiqahmadkhawaja/AccountBook/releases/download/latest/version.json";
    private static final String OTA_ZIP_URL = "https://github.com/laiqahmadkhawaja/AccountBook/releases/download/latest/www-update.zip";
    private static final String OTA_APK_URL = "https://github.com/laiqahmadkhawaja/AccountBook/releases/download/latest/app-release.apk";

    private WebView webView;
    private LinearLayout loadingLayout;
    private TextView loadingText;
    private Process phpProcess;
    private PermissionRequest pendingWebPermissionRequest;
    private ValueCallback<Uri[]> fileUploadCallback;
    private ActivityResultLauncher<Intent> fileChooserLauncher;
    private File pendingApkInstall = null;
    private final StringBuilder phpLog = new StringBuilder();

    @SuppressLint("SetJavaScriptEnabled")
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        WebView.enableSlowWholeDocumentDraw();

        fileChooserLauncher = registerForActivityResult(
                new ActivityResultContracts.StartActivityForResult(),
                result -> {
                    if (fileUploadCallback != null) {
                        Uri[] results = WebChromeClient.FileChooserParams.parseResult(result.getResultCode(), result.getData());
                        fileUploadCallback.onReceiveValue(results);
                        fileUploadCallback = null;
                    }
                }
        );

        FrameLayout root = new FrameLayout(this);

        webView = new WebView(this);
        webView.setVisibility(View.GONE);
        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(true);
        settings.setJavaScriptCanOpenWindowsAutomatically(true);
        settings.setSupportMultipleWindows(false);
        settings.setMediaPlaybackRequiresUserGesture(false);

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri uri = request != null ? request.getUrl() : null;
                if (uri == null) return false;
                String url = uri.toString();
                if (url.startsWith(BASE_URL)) {
                    return false;
                }
                try {
                    Intent intent = new Intent(Intent.ACTION_VIEW, uri);
                    startActivity(intent);
                } catch (ActivityNotFoundException e) {
                    Toast.makeText(MainActivity.this, "No app found to open link", Toast.LENGTH_SHORT).show();
                }
                return true;
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                super.onPageFinished(view, url);
                view.evaluateJavascript(
                        "window.print = function(){ if(window.AccountBookAndroid){ window.AccountBookAndroid.printPage(); } };",
                        null
                );
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request != null && request.isForMainFrame()) {
                    showErrorScreen("WebView Error: " + error.getDescription() + "\nURL: " + request.getUrl());
                }
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onJsConfirm(WebView view, String url, String message, JsResult result) {
                boolean isDelete = message != null && message.toLowerCase().contains("delete");
                new AlertDialog.Builder(MainActivity.this)
                        .setTitle(isDelete ? "Confirm Delete" : getString(R.string.app_name))
                        .setMessage(message)
                        .setPositiveButton(isDelete ? "Delete" : "Confirm", (d, w) -> result.confirm())
                        .setNegativeButton("Cancel", (d, w) -> result.cancel())
                        .setOnCancelListener(d -> result.cancel())
                        .show();
                return true;
            }

            @Override
            public boolean onJsAlert(WebView view, String url, String message, JsResult result) {
                new AlertDialog.Builder(MainActivity.this)
                        .setTitle(getString(R.string.app_name))
                        .setMessage(message)
                        .setPositiveButton("OK", (d, w) -> result.confirm())
                        .setOnCancelListener(d -> result.cancel())
                        .show();
                return true;
            }

            @Override
            public void onPermissionRequest(final PermissionRequest request) {
                runOnUiThread(() -> {
                    boolean needsCamera = false;
                    for (String res : request.getResources()) {
                        if (PermissionRequest.RESOURCE_VIDEO_CAPTURE.equals(res)) {
                            needsCamera = true;
                            break;
                        }
                    }
                    if (needsCamera && ContextCompat.checkSelfPermission(MainActivity.this, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                        pendingWebPermissionRequest = request;
                        ActivityCompat.requestPermissions(MainActivity.this, new String[]{Manifest.permission.CAMERA}, REQ_CAMERA);
                    } else {
                        request.grant(request.getResources());
                    }
                });
            }

            @Override
            public boolean onShowFileChooser(WebView webView, ValueCallback<Uri[]> filePathCallback, FileChooserParams fileChooserParams) {
                if (fileUploadCallback != null) {
                    fileUploadCallback.onReceiveValue(null);
                }
                fileUploadCallback = filePathCallback;
                Intent intent = null;
                if (fileChooserParams != null) {
                    try {
                        intent = fileChooserParams.createIntent();
                    } catch (Exception ignored) {}
                }
                if (intent == null) {
                    intent = new Intent(Intent.ACTION_GET_CONTENT);
                    intent.addCategory(Intent.CATEGORY_OPENABLE);
                    intent.setType("*/*");
                }
                try {
                    fileChooserLauncher.launch(intent);
                } catch (ActivityNotFoundException e) {
                    Intent fallback = new Intent(Intent.ACTION_GET_CONTENT);
                    fallback.addCategory(Intent.CATEGORY_OPENABLE);
                    fallback.setType("*/*");
                    fileChooserLauncher.launch(Intent.createChooser(fallback, "Select File"));
                }
                return true;
            }
        });

        webView.addJavascriptInterface(new AndroidBridge(), "AccountBookAndroid");

        webView.setDownloadListener((url, userAgent, contentDisposition, mimetype, contentLength) -> {
            String filename = URLUtil.guessFileName(url, contentDisposition, mimetype);
            if (!filename.endsWith(".db") && url.contains("backup")) {
                filename = "accountbook_backup.db";
            }
            String finalName = filename;
            String cookies = CookieManager.getInstance().getCookie(url);
            new Thread(() -> saveFileToDownloads(url, cookies, finalName, mimetype)).start();
        });
        root.addView(webView, new FrameLayout.LayoutParams(
                FrameLayout.LayoutParams.MATCH_PARENT,
                FrameLayout.LayoutParams.MATCH_PARENT));

        // Loading overlay
        loadingLayout = new LinearLayout(this);
        loadingLayout.setOrientation(LinearLayout.VERTICAL);
        loadingLayout.setGravity(Gravity.CENTER);
        loadingLayout.setBackgroundColor(0xFFF8FAFC);

        ProgressBar pb = new ProgressBar(this);
        loadingLayout.addView(pb);

        loadingText = new TextView(this);
        loadingText.setText("AccountBook\nStarting Offline Server...");
        loadingText.setGravity(Gravity.CENTER);
        loadingText.setPadding(32, 24, 32, 0);
        loadingText.setTextSize(16f);
        loadingLayout.addView(loadingText);

        root.addView(loadingLayout, new FrameLayout.LayoutParams(
                FrameLayout.LayoutParams.MATCH_PARENT,
                FrameLayout.LayoutParams.MATCH_PARENT));

        setContentView(root);

        if (isTrialExpired()) {
            showActivationScreen(true);
        } else {
            new Thread(this::bootOfflineServer).start();
        }
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, @NonNull String[] permissions, @NonNull int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode == REQ_CAMERA && pendingWebPermissionRequest != null) {
            if (grantResults.length > 0 && grantResults[0] == PackageManager.PERMISSION_GRANTED) {
                pendingWebPermissionRequest.grant(pendingWebPermissionRequest.getResources());
            } else {
                pendingWebPermissionRequest.deny();
            }
            pendingWebPermissionRequest = null;
        }
    }

    private String sha256Hex(String input) {
        try {
            MessageDigest md = MessageDigest.getInstance("SHA-256");
            byte[] hash = md.digest(input.getBytes(StandardCharsets.UTF_8));
            StringBuilder sb = new StringBuilder();
            for (byte b : hash) {
                sb.append(String.format("%02X", b));
            }
            return sb.toString();
        } catch (Exception e) {
            return "";
        }
    }

    @SuppressLint("HardwareIds")
    private String getAndroidDeviceId() {
        String id = Settings.Secure.getString(getContentResolver(), Settings.Secure.ANDROID_ID);
        return id != null ? id : "UNKNOWN";
    }

    private String getDeviceCode() {
        String h = sha256Hex("AB_DEV_" + getAndroidDeviceId());
        if (h.length() < 8) return "0000-0000";
        return h.substring(0, 4) + "-" + h.substring(4, 8);
    }

    private String computeExpectedKey(String deviceCode) {
        String clean = deviceCode.replace("-", "").trim().toUpperCase(java.util.Locale.US);
        String h = sha256Hex(clean + ":" + LICENSE_SECRET);
        return h.length() >= 8 ? h.substring(0, 8) : h;
    }

    private boolean isAppActivated() {
        SharedPreferences prefs = getSharedPreferences("accountbook_prefs", MODE_PRIVATE);
        String savedDev = prefs.getString("activated_device", "");
        String savedKey = prefs.getString("activation_key", "");
        if (savedDev.isEmpty() || savedKey.isEmpty()) return false;
        return savedDev.equals(getAndroidDeviceId()) && savedKey.equals(computeExpectedKey(getDeviceCode()));
    }

    private long getTrialElapsedMs() {
        SharedPreferences prefs = getSharedPreferences("accountbook_prefs", MODE_PRIVATE);
        long now = System.currentTimeMillis();
        long start = prefs.getLong("trial_start_ms", 0L);
        long maxSeen = prefs.getLong("trial_max_ms", 0L);
        if (start == 0L) {
            start = now;
            maxSeen = now;
            prefs.edit().putLong("trial_start_ms", start).putLong("trial_max_ms", maxSeen).apply();
        } else if (now > maxSeen) {
            maxSeen = now;
            prefs.edit().putLong("trial_max_ms", maxSeen).apply();
        }
        return Math.max(0L, Math.max(now, maxSeen) - start);
    }

    private int getTrialDaysLeft() {
        if (isAppActivated()) return 999;
        long rem = TRIAL_DURATION_MS - getTrialElapsedMs();
        if (rem <= 0) return 0;
        return (int) Math.ceil(rem / (24.0 * 60.0 * 60.0 * 1000.0));
    }

    private boolean isTrialExpired() {
        if (isAppActivated()) return false;
        return getTrialElapsedMs() >= TRIAL_DURATION_MS;
    }

    private void showActivationScreen(boolean blocking) {
        String devCode = getDeviceCode();

        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(48, 36, 48, 36);

        TextView info = new TextView(this);
        info.setText((blocking ? "Your 3-day trial has expired.\n" : "Activate your license to remove trial limits.\n")
                + "Send this Device Code to the developer to get your Activation Key:\n\nDevice Code: " + devCode);
        info.setTextSize(15f);
        info.setTextIsSelectable(true);
        box.addView(info);

        Button copyBtn = new Button(this);
        copyBtn.setText("Copy Device Code");
        copyBtn.setOnClickListener(v -> {
            ClipboardManager cm = (ClipboardManager) getSystemService(Context.CLIPBOARD_SERVICE);
            if (cm != null) {
                cm.setPrimaryClip(ClipData.newPlainText("Device Code", devCode));
                Toast.makeText(this, "Copied: " + devCode, Toast.LENGTH_SHORT).show();
            }
        });
        box.addView(copyBtn);

        EditText keyInput = new EditText(this);
        keyInput.setHint("Enter 8-char Activation Key");
        keyInput.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS);
        box.addView(keyInput);

        AlertDialog.Builder builder = new AlertDialog.Builder(this)
                .setTitle(blocking ? "Trial Expired — Activate" : "Activate AccountBook")
                .setView(box)
                .setCancelable(!blocking)
                .setPositiveButton("Activate", null);

        if (!blocking) {
            builder.setNegativeButton("Close", null);
        }

        AlertDialog dialog = builder.create();
        dialog.show();
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String entered = keyInput.getText().toString().replace("-", "").replace(" ", "").trim().toUpperCase(java.util.Locale.US);
            if (entered.equals(computeExpectedKey(devCode))) {
                getSharedPreferences("accountbook_prefs", MODE_PRIVATE).edit()
                        .putString("activated_device", getAndroidDeviceId())
                        .putString("activation_key", entered)
                        .apply();
                Toast.makeText(this, "AccountBook Activated!", Toast.LENGTH_LONG).show();
                dialog.dismiss();
                if (blocking) {
                    new Thread(this::bootOfflineServer).start();
                } else if (webView != null) {
                    webView.reload();
                }
            } else {
                Toast.makeText(this, "Invalid Activation Key for this device", Toast.LENGTH_LONG).show();
            }
        });
    }

    private void setStatus(String text) {
        runOnUiThread(() -> {
            if (loadingText != null) loadingText.setText(text);
        });
    }

    private void appendLog(String line) {
        synchronized (phpLog) {
            if (phpLog.length() > 4000) {
                phpLog.delete(0, phpLog.length() - 2000);
            }
            phpLog.append(line).append("\n");
        }
    }

    private void showErrorScreen(String msg) {
        runOnUiThread(() -> {
            String exitInfo = "";
            if (phpProcess != null) {
                try {
                    exitInfo = "\nPHP Exit Code: " + phpProcess.exitValue();
                } catch (IllegalThreadStateException e) {
                    exitInfo = "\nPHP Process: still running";
                }
            }
            String logs;
            synchronized (phpLog) {
                logs = phpLog.toString();
            }
            String fullMsg = msg + exitInfo + "\n\n--- PHP Logs ---\n" + logs;

            loadingLayout.removeAllViews();
            loadingLayout.setVisibility(View.VISIBLE);
            webView.setVisibility(View.GONE);

            ScrollView sv = new ScrollView(this);
            TextView tv = new TextView(this);
            tv.setText(fullMsg);
            tv.setPadding(32, 48, 32, 32);
            tv.setTextSize(13f);
            tv.setTextIsSelectable(true);
            sv.addView(tv);
            loadingLayout.addView(sv, new LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.MATCH_PARENT));
        });
    }

    private void checkAndApplyOtaUpdate(File wwwDir) {
        try {
            String localCommit = "";
            File localVerFile = new File(wwwDir, "ota_version.json");
            if (localVerFile.exists()) {
                try (FileInputStream fis = new FileInputStream(localVerFile)) {
                    byte[] data = readAllBytes(fis);
                    JSONObject obj = new JSONObject(new String(data, StandardCharsets.UTF_8));
                    localCommit = obj.optString("commit", "");
                }
            }

            HttpURLConnection conn = (HttpURLConnection) new URL(OTA_VERSION_URL).openConnection();
            conn.setConnectTimeout(2500);
            conn.setReadTimeout(2500);
            conn.setInstanceFollowRedirects(true);
            if (conn.getResponseCode() != 200) {
                conn.disconnect();
                return;
            }

            String remoteJson;
            try (InputStream is = conn.getInputStream()) {
                remoteJson = new String(readAllBytes(is), StandardCharsets.UTF_8);
            }
            conn.disconnect();

            JSONObject remoteObj = new JSONObject(remoteJson);
            int remoteApkVersion = remoteObj.optInt("apk_version", 0);
            long currentApkVersion = getInstalledVersionCode();
            if (remoteApkVersion > currentApkVersion) {
                promptAndInstallApkUpdate(remoteApkVersion);
            }

            String remoteCommit = remoteObj.optString("commit", "");
            if (remoteCommit.isEmpty() || remoteCommit.equals(localCommit)) {
                return;
            }

            setStatus("AccountBook\nDownloading Update (" + remoteCommit.substring(0, Math.min(7, remoteCommit.length())) + ")...");
            saveDbBackupToDownloads(true);

            HttpURLConnection zipConn = (HttpURLConnection) new URL(OTA_ZIP_URL).openConnection();
            zipConn.setConnectTimeout(5000);
            zipConn.setReadTimeout(20000);
            zipConn.setInstanceFollowRedirects(true);
            if (zipConn.getResponseCode() != 200) {
                zipConn.disconnect();
                return;
            }

            String canonicalDest = wwwDir.getCanonicalPath() + File.separator;
            try (ZipInputStream zis = new ZipInputStream(new BufferedInputStream(zipConn.getInputStream()))) {
                ZipEntry entry;
                byte[] buf = new byte[8192];
                while ((entry = zis.getNextEntry()) != null) {
                    File outFile = new File(wwwDir, entry.getName());
                    if (!outFile.getCanonicalPath().startsWith(canonicalDest)) {
                        continue;
                    }
                    if (entry.isDirectory()) {
                        outFile.mkdirs();
                    } else {
                        File parent = outFile.getParentFile();
                        if (parent != null && !parent.exists()) parent.mkdirs();
                        try (FileOutputStream fos = new FileOutputStream(outFile)) {
                            int len;
                            while ((len = zis.read(buf)) > 0) {
                                fos.write(buf, 0, len);
                            }
                        }
                    }
                    zis.closeEntry();
                }
            }
            zipConn.disconnect();
            appendLog("OTA updated to " + remoteCommit);
        } catch (Exception e) {
            appendLog("OTA skipped (offline or unavailable): " + e.getMessage());
        }
    }

    public class AndroidBridge {
        @JavascriptInterface
        public String getLicenseStatus() {
            try {
                JSONObject obj = new JSONObject();
                obj.put("activated", isAppActivated());
                obj.put("deviceCode", getDeviceCode());
                obj.put("trialDaysLeft", getTrialDaysLeft());
                obj.put("expired", isTrialExpired());
                return obj.toString();
            } catch (Exception e) {
                return "{\"activated\":false,\"deviceCode\":\"\",\"trialDaysLeft\":3,\"expired\":false}";
            }
        }

        @JavascriptInterface
        public void openActivationDialog() {
            runOnUiThread(() -> showActivationScreen(false));
        }

        @JavascriptInterface
        public boolean canUseBiometric() {
            BiometricManager bm = BiometricManager.from(MainActivity.this);
            int res = bm.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_STRONG | BiometricManager.Authenticators.BIOMETRIC_WEAK);
            return res == BiometricManager.BIOMETRIC_SUCCESS;
        }

        @JavascriptInterface
        public void authenticateBiometric() {
            runOnUiThread(() -> {
                BiometricPrompt.PromptInfo info = new BiometricPrompt.PromptInfo.Builder()
                        .setTitle(getString(R.string.app_name))
                        .setSubtitle("Use fingerprint to unlock")
                        .setNegativeButtonText("Use PIN")
                        .build();
                BiometricPrompt prompt = new BiometricPrompt(
                        MainActivity.this,
                        ContextCompat.getMainExecutor(MainActivity.this),
                        new BiometricPrompt.AuthenticationCallback() {
                            @Override
                            public void onAuthenticationSucceeded(@NonNull BiometricPrompt.AuthenticationResult result) {
                                if (webView != null) {
                                    webView.evaluateJavascript("if(window.onAndroidBiometricSuccess) window.onAndroidBiometricSuccess();", null);
                                }
                            }

                            @Override
                            public void onAuthenticationError(int errorCode, @NonNull CharSequence errString) {
                                if (webView != null && errorCode != BiometricPrompt.ERROR_NEGATIVE_BUTTON && errorCode != BiometricPrompt.ERROR_USER_CANCELED) {
                                    webView.evaluateJavascript("if(window.onAndroidBiometricError) window.onAndroidBiometricError(" + JSONObject.quote(errString.toString()) + ");", null);
                                }
                            }
                        }
                );
                prompt.authenticate(info);
            });
        }

        @JavascriptInterface
        public void printPage() {
            runOnUiThread(MainActivity.this::printCurrentPage);
        }

        @JavascriptInterface
        public void downloadPdf(String filename) {
            runOnUiThread(() -> captureWebViewAndRun(filename, "download_pdf"));
        }

        @JavascriptInterface
        public void sharePdf(String filename) {
            runOnUiThread(() -> captureWebViewAndRun(filename, "share_pdf"));
        }

        @JavascriptInterface
        public void shareImage(String filename) {
            runOnUiThread(() -> captureWebViewAndRun(filename, "share_image"));
        }

        @JavascriptInterface
        public void exportSqliteBackup() {
            new Thread(() -> saveDbBackupToDownloads(false)).start();
        }
    }

    private void saveDbBackupToDownloads(boolean silent) {
        File dbFile = new File(getFilesDir(), "accountbook.db");
        if (!dbFile.exists() || dbFile.length() == 0) {
            if (!silent) notifyBackupResult(false, "Database file not found at " + dbFile.getAbsolutePath());
            return;
        }
        String ts = new java.text.SimpleDateFormat("yyyyMMdd_HHmmss", java.util.Locale.US).format(new java.util.Date());
        String filename = (silent ? "accountbook_auto_backup_" : "accountbook_backup_") + ts + ".db";
        try (InputStream in = new FileInputStream(dbFile)) {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                ContentValues values = new ContentValues();
                values.put(MediaStore.Downloads.DISPLAY_NAME, filename);
                values.put(MediaStore.Downloads.MIME_TYPE, "application/octet-stream");
                values.put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS + "/AccountBook");
                Uri uri = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
                if (uri == null) {
                    throw new IOException("MediaStore returned null URI");
                }
                try (OutputStream out = getContentResolver().openOutputStream(uri)) {
                    if (out == null) throw new IOException("Failed to open output stream");
                    copyStream(in, out);
                }
            } else {
                File dir = new File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS), "AccountBook");
                if (!dir.exists()) dir.mkdirs();
                try (OutputStream out = new FileOutputStream(new File(dir, filename))) {
                    copyStream(in, out);
                }
            }
            if (!silent) notifyBackupResult(true, "Backup saved (Downloads/AccountBook/" + filename + ")");
            appendLog("Backup saved: Downloads/AccountBook/" + filename);
        } catch (Exception e) {
            if (!silent) notifyBackupResult(false, "Backup error: " + e.getMessage());
            appendLog("Auto-backup skipped: " + e.getMessage());
        }
    }

    private void notifyBackupResult(boolean ok, String message) {
        runOnUiThread(() -> {
            Toast.makeText(MainActivity.this, message, Toast.LENGTH_LONG).show();
            if (webView != null) {
                String js = "if(window.onAndroidBackupResult){window.onAndroidBackupResult("
                        + (ok ? "true" : "false") + "," + JSONObject.quote(message) + ");}";
                webView.evaluateJavascript(js, null);
            }
        });
    }

    private void saveFileToDownloads(String fileUrl, String cookies, String filename, String mimetype) {
        try {
            HttpURLConnection conn = (HttpURLConnection) new URL(fileUrl).openConnection();
            if (cookies != null && !cookies.isEmpty()) {
                conn.setRequestProperty("Cookie", cookies);
            }
            conn.setConnectTimeout(5000);
            conn.setReadTimeout(30000);
            int code = conn.getResponseCode();
            if (code != 200) {
                conn.disconnect();
                runOnUiThread(() -> Toast.makeText(this, "Download failed (" + code + ")", Toast.LENGTH_LONG).show());
                return;
            }

            try (InputStream in = conn.getInputStream()) {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                    ContentValues values = new ContentValues();
                    values.put(MediaStore.Downloads.DISPLAY_NAME, filename);
                    values.put(MediaStore.Downloads.MIME_TYPE, mimetype != null ? mimetype : "application/octet-stream");
                    values.put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
                    Uri uri = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
                    if (uri != null) {
                        try (OutputStream out = getContentResolver().openOutputStream(uri)) {
                            copyStream(in, out);
                        }
                    }
                } else {
                    File dir = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
                    if (!dir.exists()) dir.mkdirs();
                    File outFile = new File(dir, filename);
                    try (OutputStream out = new FileOutputStream(outFile)) {
                        copyStream(in, out);
                    }
                }
            }
            conn.disconnect();
            runOnUiThread(() -> Toast.makeText(this, "Saved to Downloads: " + filename, Toast.LENGTH_LONG).show());
        } catch (Exception e) {
            runOnUiThread(() -> Toast.makeText(this, "Download error: " + e.getMessage(), Toast.LENGTH_LONG).show());
        }
    }

    private void copyStream(InputStream in, OutputStream out) throws IOException {
        byte[] buf = new byte[8192];
        int len;
        while ((len = in.read(buf)) > 0) {
            out.write(buf, 0, len);
        }
    }

    private byte[] readAllBytes(InputStream is) throws IOException {
        ByteArrayOutputStream baos = new ByteArrayOutputStream();
        byte[] buf = new byte[4096];
        int len;
        while ((len = is.read(buf)) > 0) {
            baos.write(buf, 0, len);
        }
        return baos.toByteArray();
    }

    private void bootOfflineServer() {
        try {
            File wwwDir = new File(getFilesDir(), "www");
            File dbFile = new File(getFilesDir(), "accountbook.db");
            File tmpDir = getCacheDir();

            // Clear PHP session files & cookies on cold start (full close -> auto-lock, Recents -> stays unlocked)
            File[] cachedFiles = tmpDir.listFiles();
            if (cachedFiles != null) {
                for (File f : cachedFiles) {
                    if (f.isFile() && f.getName().startsWith("sess_")) {
                        f.delete();
                    }
                }
            }
            runOnUiThread(() -> {
                CookieManager.getInstance().removeSessionCookies(null);
                CookieManager.getInstance().flush();
            });

            SharedPreferences prefs = getSharedPreferences("accountbook_prefs", MODE_PRIVATE);
            long currentVersion = getInstalledVersionCode();
            long extractedVersion = prefs.getLong("extracted_version", -1);

            if (!wwwDir.exists() || extractedVersion != currentVersion) {
                copyAssetFolder(getAssets(), "www", wwwDir);
                prefs.edit().putLong("extracted_version", currentVersion).apply();
            }

            checkAndApplyOtaUpdate(wwwDir);
            setStatus("AccountBook\nStarting Offline Server...");

            File phpBin = new File(getApplicationInfo().nativeLibraryDir, "libphp_cli.so");
            appendLog("PHP bin: " + phpBin.getAbsolutePath() + " exists=" + phpBin.exists() + " canExec=" + phpBin.canExecute());
            if (!phpBin.exists()) {
                showErrorScreen("PHP binary missing in APK!");
                return;
            }
            phpBin.setExecutable(true);

            ProcessBuilder pb = new ProcessBuilder(
                    phpBin.getAbsolutePath(),
                    "-d", "session.save_path=" + tmpDir.getAbsolutePath(),
                    "-d", "upload_tmp_dir=" + tmpDir.getAbsolutePath(),
                    "-d", "sys_temp_dir=" + tmpDir.getAbsolutePath(),
                    "-d", "upload_max_filesize=64M",
                    "-d", "post_max_size=64M",
                    "-d", "display_errors=1",
                    "-S", "127.0.0.1:" + PORT,
                    "-t", wwwDir.getAbsolutePath()
            );
            Map<String, String> env = pb.environment();
            env.put("APP_DB_DRIVER", "sqlite");
            env.put("APP_SQLITE_PATH", dbFile.getAbsolutePath());
            env.put("TMPDIR", tmpDir.getAbsolutePath());
            pb.redirectErrorStream(true);

            phpProcess = pb.start();

            new Thread(() -> {
                try (BufferedReader br = new BufferedReader(new InputStreamReader(phpProcess.getInputStream()))) {
                    String line;
                    while ((line = br.readLine()) != null) {
                        appendLog(line);
                    }
                } catch (IOException ignored) {}
            }).start();

            if (waitForPort("127.0.0.1", PORT, 10000)) {
                runOnUiThread(() -> {
                    loadingLayout.setVisibility(View.GONE);
                    webView.setVisibility(View.VISIBLE);
                    webView.loadUrl(BASE_URL);
                });
            } else {
                showErrorScreen("Failed to start local PHP server on port " + PORT);
            }
        } catch (Exception e) {
            showErrorScreen("Startup error: " + e.getMessage());
        }
    }

    private boolean waitForPort(String host, int port, int timeoutMs) {
        long deadline = System.currentTimeMillis() + timeoutMs;
        while (System.currentTimeMillis() < deadline) {
            try (Socket s = new Socket()) {
                s.connect(new InetSocketAddress(host, port), 200);
                return true;
            } catch (IOException ignored) {
                try {
                    Thread.sleep(150);
                } catch (InterruptedException ie) {
                    return false;
                }
            }
        }
        return false;
    }

    private void copyAssetFolder(AssetManager assets, String assetPath, File destDir) throws IOException {
        String[] list = assets.list(assetPath);
        if (list == null || list.length == 0) {
            copyAssetFile(assets, assetPath, destDir);
            return;
        }
        if (!destDir.exists() && !destDir.mkdirs()) {
            throw new IOException("Failed to create directory: " + destDir);
        }
        for (String name : list) {
            copyAssetFolder(assets, assetPath + "/" + name, new File(destDir, name));
        }
    }

    private void copyAssetFile(AssetManager assets, String assetPath, File destFile) throws IOException {
        File parent = destFile.getParentFile();
        if (parent != null && !parent.exists()) {
            parent.mkdirs();
        }
        try (InputStream in = assets.open(assetPath);
             OutputStream out = new FileOutputStream(destFile)) {
            byte[] buf = new byte[8192];
            int len;
            while ((len = in.read(buf)) > 0) {
                out.write(buf, 0, len);
            }
        }
    }

    public void printCurrentPage() {
        PrintManager printManager = (PrintManager) getSystemService(Context.PRINT_SERVICE);
        if (printManager != null && webView != null) {
            PrintDocumentAdapter adapter = webView.createPrintDocumentAdapter("AccountBook-Print");
            printManager.print("AccountBook-Print", adapter, new PrintAttributes.Builder().build());
        }
    }

    private String sanitizeFilename(String name, String ext) {
        String base = (name == null || name.trim().isEmpty()) ? "AccountBook" : name.trim().replaceAll("[^a-zA-Z0-9._-]", "_");
        if (!base.toLowerCase().endsWith("." + ext)) {
            base += "." + ext;
        }
        return base;
    }

    private void captureWebViewAndRun(String rawName, String mode) {
        if (webView == null) return;
        // Temporarily hide .no-print / .toolbar and measure exact printable height
        String prepJs = "(function(){" +
                "document.querySelectorAll('.no-print, .toolbar').forEach(el => { el.dataset._prevDisp = el.style.display; el.style.display = 'none'; });" +
                "document.body.dataset._prevBg = document.body.style.background;" +
                "document.body.dataset._prevPad = document.body.style.padding;" +
                "document.body.style.background = '#ffffff';" +
                "document.body.style.padding = '8px';" +
                "var t = document.querySelector('#print-area .thermal-paper, .excel-sheet, .thermal-sheet, .sheet, main.container');" +
                "if (!t) return 0;" +
                "var r = t.getBoundingClientRect();" +
                "return Math.ceil(r.bottom + window.scrollY + 12);" +
                "})();";
        webView.evaluateJavascript(prepJs, val -> {
            int measuredCssH = 0;
            try {
                measuredCssH = (int) Math.ceil(Double.parseDouble(val.replace("\"", "").trim()));
            } catch (Exception ignored) {}
            final int targetCssH = measuredCssH;
            webView.postDelayed(() -> {
                    try {
                        int contentW = Math.max(1, webView.getWidth());
                        int viewH = Math.max(1, webView.getHeight());
                        int contentH = targetCssH > 20
                                ? (int) Math.ceil(targetCssH * webView.getScale())
                                : Math.max(viewH, (int) Math.ceil(webView.getContentHeight() * webView.getScale()));
                        if (contentH <= 1) contentH = viewH;

                        Bitmap fullBmp = Bitmap.createBitmap(contentW, contentH, Bitmap.Config.ARGB_8888);
                        Canvas bmpCanvas = new Canvas(fullBmp);
                        bmpCanvas.drawColor(Color.WHITE);
                        int prevScrollX = webView.getScrollX();
                        int prevScrollY = webView.getScrollY();
                        for (int sy = 0; sy < contentH; sy += viewH) {
                            webView.scrollTo(0, sy);
                            bmpCanvas.save();
                            bmpCanvas.translate(0, sy);
                            webView.draw(bmpCanvas);
                            bmpCanvas.restore();
                        }
                        webView.scrollTo(prevScrollX, prevScrollY);

                        if ("share_image".equals(mode)) {
                            String fname = sanitizeFilename(rawName, "png");
                            File shareDir = new File(getCacheDir(), "shared");
                            if (!shareDir.exists()) shareDir.mkdirs();
                            File outFile = new File(shareDir, fname);
                            try (FileOutputStream fos = new FileOutputStream(outFile)) {
                                fullBmp.compress(Bitmap.CompressFormat.PNG, 95, fos);
                            }
                            fullBmp.recycle();
                            shareFileViaIntent(outFile, "image/png", "Share Image");
                        } else {
                            // Build A4 multi-page PDF (595 x 842 pt)
                            int pageW = 595;
                            int pageH = 842;
                            int margin = 20;
                            int drawW = pageW - (margin * 2);
                            float scale = (float) drawW / (float) contentW;
                            int scaledTotalH = (int) Math.ceil(contentH * scale);
                            int drawHPerPage = pageH - (margin * 2);

                            Bitmap scaledBmp = Bitmap.createScaledBitmap(fullBmp, drawW, Math.max(1, scaledTotalH), true);
                            fullBmp.recycle();

                            PdfDocument doc = new PdfDocument();
                            int y = 0;
                            int pageNum = 1;
                            while (y < scaledTotalH) {
                                PdfDocument.PageInfo info = new PdfDocument.PageInfo.Builder(pageW, pageH, pageNum++).create();
                                PdfDocument.Page page = doc.startPage(info);
                                Canvas c = page.getCanvas();
                                c.drawColor(Color.WHITE);
                                int sliceH = Math.min(drawHPerPage, scaledTotalH - y);
                                android.graphics.Rect src = new android.graphics.Rect(0, y, drawW, y + sliceH);
                                android.graphics.Rect dst = new android.graphics.Rect(margin, margin, margin + drawW, margin + sliceH);
                                c.drawBitmap(scaledBmp, src, dst, null);
                                doc.finishPage(page);
                                y += sliceH;
                            }
                            scaledBmp.recycle();

                            String fname = sanitizeFilename(rawName, "pdf");
                            if ("download_pdf".equals(mode)) {
                                savePdfToDownloads(doc, fname);
                                doc.close();
                            } else {
                                File shareDir = new File(getCacheDir(), "shared");
                                if (!shareDir.exists()) shareDir.mkdirs();
                                File outFile = new File(shareDir, fname);
                                try (FileOutputStream fos = new FileOutputStream(outFile)) {
                                    doc.writeTo(fos);
                                }
                                doc.close();
                                shareFileViaIntent(outFile, "application/pdf", "Share PDF");
                            }
                        }
                    } catch (Exception e) {
                        Toast.makeText(MainActivity.this, "Export error: " + e.getMessage(), Toast.LENGTH_LONG).show();
                    } finally {
                        webView.evaluateJavascript(
                                "document.querySelectorAll('.no-print, .toolbar').forEach(el => { el.style.display = el.dataset._prevDisp || ''; });" +
                                "document.body.style.background = document.body.dataset._prevBg || '';" +
                                "document.body.style.padding = document.body.dataset._prevPad || '';" +
                                "document.body.classList.remove('capture-print-only');",
                                null
                        );
                    }
                }, 120);
        });
    }

    private void savePdfToDownloads(PdfDocument doc, String filename) throws IOException {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            ContentValues values = new ContentValues();
            values.put(MediaStore.Downloads.DISPLAY_NAME, filename);
            values.put(MediaStore.Downloads.MIME_TYPE, "application/pdf");
            values.put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
            Uri uri = getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
            if (uri == null) throw new IOException("MediaStore returned null URI");
            try (OutputStream out = getContentResolver().openOutputStream(uri)) {
                if (out == null) throw new IOException("Failed to open output stream");
                doc.writeTo(out);
            }
        } else {
            File dir = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
            if (!dir.exists()) dir.mkdirs();
            try (FileOutputStream out = new FileOutputStream(new File(dir, filename))) {
                doc.writeTo(out);
            }
        }
        Toast.makeText(this, "PDF saved: Downloads/" + filename, Toast.LENGTH_LONG).show();
    }

    private long getInstalledVersionCode() {
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                return getPackageManager().getPackageInfo(getPackageName(), 0).getLongVersionCode();
            }
            return getPackageManager().getPackageInfo(getPackageName(), 0).versionCode;
        } catch (PackageManager.NameNotFoundException ignored) {
            return 1;
        }
    }

    private void promptAndInstallApkUpdate(int remoteVersion) {
        new Thread(() -> {
            try {
                saveDbBackupToDownloads(true);
                HttpURLConnection conn = (HttpURLConnection) new URL(OTA_APK_URL).openConnection();
                conn.setConnectTimeout(8000);
                conn.setReadTimeout(60000);
                conn.setInstanceFollowRedirects(true);
                if (conn.getResponseCode() != 200) {
                    conn.disconnect();
                    return;
                }
                File shareDir = new File(getCacheDir(), "shared");
                if (!shareDir.exists()) shareDir.mkdirs();
                File apkFile = new File(shareDir, "AccountBook-update.apk");
                try (InputStream in = new BufferedInputStream(conn.getInputStream());
                     FileOutputStream out = new FileOutputStream(apkFile)) {
                    copyStream(in, out);
                }
                conn.disconnect();

                runOnUiThread(() -> {
                    if (isFinishing() || isDestroyed()) return;
                    new AlertDialog.Builder(MainActivity.this)
                            .setTitle("App Update Available (v" + remoteVersion + ")")
                            .setMessage("A new version of AccountBook APK is downloaded and ready to install.")
                            .setPositiveButton("Install Now", (d, w) -> installApkFile(apkFile))
                            .setNegativeButton("Later", null)
                            .show();
                });
            } catch (Exception e) {
                appendLog("APK auto-update skipped: " + e.getMessage());
            }
        }).start();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (pendingApkInstall != null && Build.VERSION.SDK_INT >= Build.VERSION_CODES.O
                && getPackageManager().canRequestPackageInstalls()) {
            File toInstall = pendingApkInstall;
            pendingApkInstall = null;
            installApkFile(toInstall);
        }
    }

    private void installApkFile(File apkFile) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && !getPackageManager().canRequestPackageInstalls()) {
            pendingApkInstall = apkFile;
            Toast.makeText(this, "Please allow 'Install unknown apps' for AccountBook", Toast.LENGTH_LONG).show();
            Intent permIntent = new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + getPackageName()));
            startActivity(permIntent);
            return;
        }
        Uri apkUri = FileProvider.getUriForFile(this, getPackageName() + ".fileprovider", apkFile);
        Intent intent = new Intent(Intent.ACTION_VIEW);
        intent.setDataAndType(apkUri, "application/vnd.android.package-archive");
        intent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
        startActivity(intent);
    }

    private void shareFileViaIntent(File file, String mimeType, String chooserTitle) {
        Uri uri = FileProvider.getUriForFile(this, getPackageName() + ".fileprovider", file);
        Intent intent = new Intent(Intent.ACTION_SEND);
        intent.setType(mimeType);
        intent.putExtra(Intent.EXTRA_STREAM, uri);
        intent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        startActivity(Intent.createChooser(intent, chooserTitle));
    }

    @Override
    public void onBackPressed() {
        if (webView != null && webView.canGoBack()) {
            webView.goBack();
            return;
        }
        if (webView != null && webView.getVisibility() == View.VISIBLE) {
            webView.evaluateJavascript(
                    "(function(){ return typeof window.handleAndroidBack === 'function' ? window.handleAndroidBack() : false; })();",
                    val -> {
                        if (!"true".equals(val)) {
                            finish();
                        }
                    }
            );
            return;
        }
        super.onBackPressed();
    }

    @Override
    protected void onDestroy() {
        if (phpProcess != null) {
            phpProcess.destroy();
            phpProcess = null;
        }
        super.onDestroy();
    }
}
