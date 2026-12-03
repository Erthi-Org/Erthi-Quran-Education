<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
return [
    "CREATE TABLE qhAppSession (
        tokenHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        personID INT UNSIGNED NOT NULL,
        roleID SMALLINT UNSIGNED NOT NULL,
        securityStamp CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        kind ENUM('pair','access') NOT NULL,
        expiresAt DATETIME NOT NULL,
        INDEX (personID),
        INDEX (expiresAt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE qhAttendanceRequest (
        personID INT UNSIGNED NOT NULL,
        requestID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        payloadHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        attendanceID INT UNSIGNED NULL,
        PRIMARY KEY (personID,requestID)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
