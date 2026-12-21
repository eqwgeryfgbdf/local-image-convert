<div align="center">

# Local Image Convert

**在自己的伺服器把 JPEG 與 PNG 轉成 WebP**

Convert WordPress uploads to WebP locally, with no remote API.

<p>
  <img src="https://img.shields.io/badge/version-1.0.0-21759B" alt="版本 1.0.0">
  <img src="https://img.shields.io/badge/WordPress-6.0%2B-21759B" alt="WordPress 6.0 以上">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-21759B" alt="PHP 7.4 以上">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-21759B" alt="授權 GPL-2.0-or-later">
</p>

</div>

## 特色

| | |
| --- | --- |
| **本機轉換** | 圖片不會傳到外部服務。 |
| **保留原檔** | WebP 存在原圖旁，不覆寫原始檔案。 |
| **批次處理** | 可一次轉換媒體庫的既有圖片。 |
| **前台輸出** | 可用 `picture` 標籤提供 WebP。 |

## 安裝

1. 從本頁 **Code → Download ZIP** 下載，解壓縮後將資料夾改名為 `local-image-convert`。
2. 上傳到 `wp-content/plugins/`。
3. 在 WordPress 後台啟用 **Local Image Convert**。

## 開始使用

1. 確認伺服器的 GD 或 Imagick 支援 WebP。
2. 啟用後到「媒體 → Local Image Convert」設定品質，預設為 82。
3. 需要時按「Convert existing images」處理既有圖片。

> [!NOTE]
> WebP 會額外占用磁碟空間。批次轉換前請先備份，並確認剩餘容量。

## 授權

[GPL-2.0-or-later](LICENSE)。作者 Roy，原為 [wordpress.yuchenglung.com](https://wordpress.yuchenglung.com) 開發。
