# Mati

**コンテンツ保護・メタタグ管理・SEO設定を簡単に制御できるWordPressプラグイン。**

[![License: GPLv3](https://img.shields.io/badge/License-GPLv3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)
[![WordPress](https://img.shields.io/badge/WordPress-7.0%2B-blue.svg)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-8.5.12%2B-blue.svg)](https://www.php.net/)
[![Version](https://img.shields.io/badge/Version-2.8.0-green.svg)](https://github.com/villyoshioka/mati/releases)

> **注意**: **コードは公開していますが、サポートは行っていません。**

---

## Mati とは？

WordPress サイトのコンテンツ保護、不要な情報の非表示、SEO や SNS 本人認証の設定を、管理画面のスイッチで行えるプラグインです。

名前は、ギリシャに伝わる青い目の形をしたお守り「Mati（マティ）」に由来します。

---

## 主な機能

- **コンテンツ保護**  
  右クリック、画像のドラッグ、文字選択、保存・印刷、ブラウザの開発者ツールの操作を制限し、画像や文章を持ち出しにくくします。文字選択の禁止は、カテゴリーや固定ページを指定して範囲を絞れます。
- **AI 学習の拒否**  
  AI のクローラーに学習を拒否する意思を、メタタグと TDMRep（テキスト・データマイニングの拒否を表明する仕組み）で伝えます。JPEG・PNG・WebP の画像ファイル（サイズ違いを含む）にも、学習を拒否する情報を書き込みます。
- **不要な情報の非表示**  
  WordPress のバージョンなど、標準で出力される情報を非表示にし、攻撃の手がかりを減らします。
- **SEO**  
  Google・Bing の所有権確認、メタディスクリプション、構造化データ（記事のタイトルや公開日、サイトの運営者や関連 URL など）を設定できます。トップページの説明文は自由に書けます。
- **SNS 本人認証**  
  Misskey・Mastodon のプロフィールに認証済みのマークを表示したり、サイトのドメインを Bluesky のハンドルにしたりできます。
- **iframe 埋め込みの許可**  
  自分のサイトを iframe で埋め込めるドメインを指定できます。
- **Carry Pod との連携**  
  [Carry Pod](https://github.com/villyoshioka/CarryPod) で静的化したサイトにも、Mati の設定を反映します。

---

## クイックスタート

1. [Releases](https://github.com/villyoshioka/mati/releases) から ZIP をダウンロードし、WordPress 管理画面の「プラグイン → プラグインを追加 → プラグインのアップロード」からインストールして有効化します。
2. 管理メニューの「Mati」を開き、使う機能をオンにします。
3. 「設定を保存」をクリックします。

---

## SNS 本人認証の設定方法

### Misskey / Mastodon

1. 「SNS本人認証設定」を開きます。
2. Misskey または Mastodon のプロフィール URL を入力します（例: `https://misskey.io/@username`）。最大 5 個まで追加できます。
3. 設定を保存します。
4. Misskey または Mastodon のプロフィール編集で、サイトの URL を追加します。
5. プロフィールに認証済みのマークが表示されます。

### Bluesky

1. 「SNS本人認証設定」を開きます。
2. 「Bluesky DID」に、ドメインを変更する前のプロフィール URL を入力します（例: `https://bsky.app/profile/username.bsky.social`）。
3. 設定を保存します。静的サイトの場合は、Carry Pod で静的化して公開します。
4. Bluesky アプリで **設定** → **アカウント** → **ハンドルを変更** → **「自分のドメインを持っています」** を選択します。
5. **「DNSパネルがない場合」** に切り替え、サイトのドメインを入力して **「テキストファイルを確認」** で認証します。

---

## 注意事項

- Mati の保護機能は、持ち出しや攻撃を難しくするものであり、完全に防ぐものではありません。技術に詳しい人なら回避できる場合があります。機密性の高い情報を扱う場合は、より専門的なセキュリティ対策を検討してください。
- AI 学習の拒否は意思表示であり、従うかどうかはクローラー側に委ねられます。
- 画像ファイルへの書き込みは、メディアライブラリの元の画像を直接書き換えます。設定を切り替えると、すでにある画像にも順に反映されます。Carry Pod の静的化中は反映を止め、終わったら再開します。

---

## プライバシー

ユーザーの追跡や個人データの収集は一切行いません。

_※ Bluesky のアカウントの確認と、アップデートの確認のときだけ、外部のサービスに接続します。Google アナリティクスの測定 ID を設定した場合は、訪問者のブラウザが Google のスクリプトを読み込みます。_

---

## ライセンス

Mati は [GPLv3 ライセンス](https://www.gnu.org/licenses/gpl-3.0) で公開しています。

---

## 開発体制

本プラグインは、開発者が設計および品質管理を行いながら、Anthropic 社の Claude を補助的に用いて開発しています。詳細は [AI 利用ポリシー](AI_POLICY.md) をご参照ください。

**Author**: Vill Yoshioka ([@villyoshioka](https://github.com/villyoshioka))
