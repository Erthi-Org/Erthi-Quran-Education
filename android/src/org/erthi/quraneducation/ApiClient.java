/** SPDX-License-Identifier: GPL-3.0-or-later */
package org.erthi.quraneducation;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.URI;
import java.nio.charset.StandardCharsets;
import javax.net.ssl.HttpsURLConnection;
import org.json.JSONException;
import org.json.JSONObject;

final class ApiClient {
    private static final String API_PATH = "/modules/QuranHifz/api/v1/index.php?resource=";
    final String server;

    static final class HttpError extends IOException {
        final int status;

        HttpError(int status) {
            this.status = status;
        }
    }

    ApiClient(String input) {
        URI uri = URI.create(input.trim()).normalize();
        if (!"https".equalsIgnoreCase(uri.getScheme()) || uri.getHost() == null
                || uri.getUserInfo() != null || uri.getRawQuery() != null
                || uri.getRawFragment() != null || uri.getPort() > 65535 || uri.getPort() == 0) {
            throw new IllegalArgumentException("HTTPS server URL required");
        }
        server = "https:" + uri.toASCIIString().substring(uri.getScheme().length() + 1)
                .replaceAll("/+$", "");
    }

    String pairingUrl() {
        return server + "/index.php?q=%2Fmodules%2FQuranHifz%2Fapp.php";
    }

    JSONObject request(String resource, String method, String token, JSONObject body)
            throws IOException, JSONException {
        HttpsURLConnection connection = (HttpsURLConnection) URI.create(server + API_PATH + resource)
                .toURL().openConnection();
        try {
            connection.setInstanceFollowRedirects(false);
            connection.setUseCaches(false);
            connection.setConnectTimeout(8000);
            connection.setReadTimeout(8000);
            connection.setRequestMethod(method);
            connection.setRequestProperty("Accept", "application/json");
            if (token != null) {
                connection.setRequestProperty("Authorization", "Bearer " + token);
            }
            if (body != null) {
                byte[] bytes = body.toString().getBytes(StandardCharsets.UTF_8);
                connection.setDoOutput(true);
                connection.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                connection.setFixedLengthStreamingMode(bytes.length);
                try (OutputStream stream = connection.getOutputStream()) {
                    stream.write(bytes);
                }
            }
            int status = connection.getResponseCode();
            if (status < 200 || status >= 300) {
                throw new HttpError(status);
            }
            try (InputStream stream = connection.getInputStream()) {
                ByteArrayOutputStream document = new ByteArrayOutputStream();
                byte[] buffer = new byte[4096];
                int size;
                while ((size = stream.read(buffer)) != -1) {
                    document.write(buffer, 0, size);
                    if (document.size() > 4_194_304) {
                        throw new IOException("Response too large");
                    }
                }
                return new JSONObject(document.toString("UTF-8"));
            }
        } finally {
            connection.disconnect();
        }
    }
}
