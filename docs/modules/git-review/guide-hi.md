# Git Review — आसान हिंदी गाइड

ये document बताता है कि Git Review tool क्या करता है, कौन-से commits दिखाता है, Git के commands कहाँ और कैसे चलते हैं, और उन पर रोक कहाँ लगी है। तकनीकी details के लिए [plan.md](plan.md) देखें।

## 1. Tool किसलिए है

Reviewer के रूप में मुझे यह देखना है कि **एक feature** (जैसे Registration) के लिए **कितना और कौन-सा code लिखा गया**, किन files में क्या बदला, एक तय तारीख़ से तय तारीख़ तक।

दूसरे features का code (जो `dev_master` से sync होकर feature branch में आया) नहीं दिखना चाहिए, क्योंकि उससे review में confusion होता है।

## 2. कैसे चलाएँ (Compare tab)

1. **Branch vs branch (by date)** चुनें।
2. **Base branch** = `dev_master`, **Feature branch** = जिस feature का review करना है (जैसे `origin/feature-mp-registration`)।
3. **From date** और **To date** चुनें।
4. **Feature work** (default) चुनें और **Compare** दबाएँ।
5. बाईं ओर commits और उनकी files दिखेंगी। किसी file पर click करने से दाईं ओर side-by-side diff दिखेगा।

**Authors** वाले checkboxes सिर्फ़ filter हैं। Default में feature पर काम करने वाले सभी लोग चुने रहते हैं।

## 3. कौन-सा commit आएगा, कौन-सा नहीं (Feature work)

| Commit | List में आएगा? |
|---|---|
| Feature branch पर किया गया normal commit (किसी ने भी किया हो) | ✅ हाँ |
| किसी का **सीधा `dev_master` पर** किया गया commit (भले वही बंदा हो) | ❌ नहीं |
| दूसरों का `dev_master` वाला काम, जो sync merge (`Merge branch 'dev_master' into feature-…`) से feature में आया | ❌ नहीं, पूरा छोड़ दिया जाता है |
| Sync merge commit ख़ुद | ❌ नहीं |
| **Feature → `dev_master` merge** (PR merge) वाला commit | ❌ merge commit ख़ुद नहीं आता। ✅ लेकिन उस merge से feature के जो commits `dev_master` में गए थे, वो आते हैं, क्योंकि वो feature पर ही लिखे गए थे |
| Teammate का pull merge (`Merge branch 'feature-…' of github…`) | ❌ merge ख़ुद नहीं। ✅ उसमें आए teammate के feature commits आते हैं |
| Feature में merge हुई कोई दूसरी छोटी branch (जो `dev_master` नहीं है, जैसे `feature-x-fix`) | ✅ उसके commits भी इसी feature के गिने जाते हैं |

**Sync merge की पहचान कैसे होती है:** merge का दूसरा parent `dev_master` की मुख्य line पर हो, **या** merge के message में `dev_master` लिखा हो।

**तारीख़:** commit की committer date देखी जाती है, From date के 00:00 से To date के 23:59 तक, India time (`GIT_REVIEW_TIMEZONE`) में।

**`dev_master` की सीमा:** `dev_master` की मुख्य line To date के end तक देखी जाती है। Feature की line पीछे चलते हुए इस line पर पहुँचते ही रुक जाती है।

**Diff:** हर commit का अपना बदलाव दिखता है, यानी उसके पहले parent से उस commit तक (`commit^1 → commit`)। इसलिए `dev_master` से आया code diff में भी नहीं आता।

### जो अभी नहीं होता (known limits)

- **Merge में conflict fix:** अगर किसी ने merge करते समय conflict हाथ से ठीक किया, तो वो बदलाव अभी नहीं दिखता।
- **Fast-forward merge:** अगर feature बिना merge commit के `dev_master` में गया, तो उसके पुराने commits अलग पहचाने नहीं जा सकते।
- **Data कितना ताज़ा है:** tool वही दिखाता है जो सर्वर पर repo में है (`origin/...` आख़िरी `git fetch` जितना नया)। Tool ख़ुद fetch नहीं करता।

### उदाहरण

```
dev_master:  init ─ M1(PR merge: f1 f2) ─ C(Ravi) ─ D(Meena) ─ E
feature:     f1 ─ f2 ─ (M1 तक) ─ f3 ─ S(sync: C D) ─ f4
```

1 से 20 तारीख़ का Feature work = **f4, f3, f2, f1**। C और D नहीं आते, क्योंकि वो sync merge S से आए थे।

## 4. दूसरे दो options

| Option | क्या दिखाता है |
|---|---|
| **Own changes** | Branch की मुख्य line (`--first-parent`) के commits, merge commits छोड़कर, चुने गए author(s) के। "What came into a branch" mode में यही चलता है |
| **All changes** | दोनों points के बीच का पूरा फ़र्क़, जिसमें sync से आया दूसरों का code भी शामिल है |

## 5. `--first-parent`: क्या है और कब काम आता है

### समस्या (असली उदाहरण)

Asha `feature-registration` पर काम कर रही है। बीच में वो `dev_master` को अपनी branch में merge करती है (sync), ताकि उसकी branch पुरानी न रहे। उस sync में Ravi का Cart और Meena का Payment का code भी उसकी branch में आ जाता है।

```
dev_master:          C(Ravi: cart) ── D(Meena: payment)
                                         │
feature-registration:  f3(Asha) ──────── S(sync merge) ── f4(Asha)
```

अब reviewer पूछता है: "feature-registration पर क्या-क्या हुआ?"

```
git log feature-registration
→ f4, S, D(Meena: payment), C(Ravi: cart), f3
```

Cart और Payment भी दिख रहे हैं, जबकि वो Registration का काम नहीं हैं। Review में यही confusion है।

### `--first-parent` क्या करता है

हर merge commit के दो parent होते हैं:

- **पहला parent:** जिस branch पर merge किया गया (यहाँ `feature-registration` की पिछली स्थिति, यानी f3)।
- **दूसरा parent:** जो branch अंदर लाई गई (यहाँ `dev_master`, यानी D)।

`--first-parent` हर merge पर सिर्फ़ **पहले parent** की तरफ़ चलता है, यानी branch की अपनी मुख्य line पर। दूसरी side (merge से आए commits) में नहीं जाता:

```
git log --first-parent feature-registration
→ f4, S, f3          (C और D नहीं)
```

अब सिर्फ़ Asha का Registration वाला काम (और sync merge S) दिखता है।

### कब काम आता है

| सवाल | `--first-parent` से जवाब |
|---|---|
| इस branch पर सीधे क्या काम हुआ? | Branch की अपनी line के commits, sync से आया code नहीं |
| `dev_master` पर कौन-कौन से features कब merge हुए? | `git log --first-parent --merges dev_master`: हर PR merge एक line में, features के अंदर के सैकड़ों commits नहीं |
| Branch एक तारीख़ पर कहाँ थी? | उस branch की line पर उस तारीख़ का आख़िरी commit (tool "Before/After" इसी से निकालता है) |

### इसकी कमी, और Feature work क्यों बना

अगर दो लोग **एक ही feature branch** पर काम करें और Rahul `git pull` करे, तो Asha के commits Rahul के pull merge के **दूसरे parent** पर चले जाते हैं:

```
feature-registration:  r1(Rahul) ── P(Rahul का pull merge) ── r2(Rahul)
                                     │
                       a1(Asha) ─────┘     (P का दूसरा parent = a1)
```

`--first-parent` में a1 छूट जाता है, जबकि वो भी Registration का काम है। इसलिए **Feature work** हर merge को देखकर फ़ैसला करता है:

- **दूसरा parent `dev_master` की line पर है** (sync merge) → दूसरी side छोड़ो।
- **कोई और merge** (teammate का pull, छोटी sub-branch) → दूसरी side में भी जाओ।

यानी Feature work = `--first-parent` + teammate का काम भी। **"Own changes"** option अब भी सिर्फ़ `--first-parent` इस्तेमाल करता है।

## 6. Tracking tab: कुछ भी ढूँढिए

Repo खोलिए → **Tracking** tab। ऊपर **Branch** चुनिए (एक branch या **All branches**) और **Period** (10 दिन, इस महीने, 3/6/12 महीने, या अपनी तारीख़ें)।

### A. Search history

सारे filters optional हैं; जितने भरेंगे, सब एक साथ लागू होंगे।

| आपका सवाल | क्या भरें |
|---|---|
| "A ने पिछले 10 दिन में कितने commits किए, किन files में?" | Person = A, Period = Last 10 days |
| "इस file में इस महीने कितने बदलाव हुए?" | File = path, Period = This month |
| "इस folder में किसने क्या बदला?" | File or folder = `app/Http/` |
| "`sendOtp(` किसने जोड़ा या हटाया?" | Code text = `sendOtp(` (बिल्कुल वैसा, बड़े-छोटे अक्षर मायने रखते हैं) |
| "Registration वाले commits" | Commit message = `registration` |

नतीजे में: कुल commits, files, जोड़ी/हटाई lines; **People** और **Files changed most** की सूची (किसी नाम या file पर click करने से search उसी पर सिमट जाती है); और हर commit की files, जिन पर click करके diff दिखता है।

### B. Who wrote this code?

Branch + **File (optional)** + code paste कीजिए + Period → **Find who wrote it**।

File न चुनें तो पूरी branch में ढूँढा जाता है: सिर्फ़ तीसरा हिस्सा (किसने जोड़ा या हटाया) चलता है, और हर commit के साथ वो files दिखती हैं जिनमें ये code जुड़ा या हटा। हर line किसने लिखी, ये देखने के लिए File चुनिए।

- **हर line किसने लिखी:** file में आपका code ढूँढकर (indentation और खाली lines को नज़रअंदाज़ करके) हर line के आगे नाम, तारीख़ और commit दिखता है। जो line चुने हुए period से पहले की है, वो "older than period" दिखती है।
- **ये lines कैसे बदलीं:** period में जिन commits ने इन lines को बदला, हर एक का diff।
- **किसने जोड़ा या हटाया:** code की सबसे लंबी line जिन commits में जुड़ी या हटी। इससे वो code भी मिल जाता है जो अब file में नहीं है।

अगर पूरा code file में नहीं मिला, तो उसकी सबसे लंबी line से ढूँढा जाता है और ऊपर चेतावनी दिखती है।

**ध्यान रखें:** All branches + 1 साल जैसी बड़ी search 20 सेकंड से ज़्यादा ले सकती है; तब period या filters छोटे कीजिए। ज़्यादा से ज़्यादा 500 commits दिखते हैं।

## 7. Git commands कहाँ चलते हैं

Terminal पर **नहीं** चलते। पूरा रास्ता ऐसे है:

```
Browser (Git Review page)
  → Laravel API  /api/git-review/v1/...      (login ज़रूरी: auth:sanctum, rate limit 300/min)
  → CompareService / HistoryReader / ...
  → GitRunner  (backend/modules/GitReview/src/Services/Git/GitRunner.php)
  → Laravel Process: `git` को सीधे चलाता है, बिना shell के, arguments की list के साथ
     (backend Docker container के अंदर, repos /repos पर read-only mounted)
```

- **कोई shell नहीं:** command एक array के रूप में चलता है, string के रूप में नहीं। इसलिए `;`, `|`, `&&` जैसी चीज़ें कुछ नहीं कर सकतीं।
- **हर command का log:** `backend/storage/logs/git-review-YYYY-MM-DD.log` में दर्ज होता है, और UI के **Logs** tab में दिखता है।
- **Claude (AI) Git नहीं चलाता:** ये tool Git चलाता है, Claude नहीं।

## 8. Command पर रोक कहाँ लगाएँ

### 1. Tool के Git commands के लिए (असली रोक)

फ़ाइल: `backend/modules/GitReview/src/Constants/GitCommands.php`

```php
final class GitCommands
{
    public const ALLOWED = ['rev-parse', 'rev-list', 'for-each-ref', 'log', 'show', 'diff', 'blame', 'cat-file', 'ls-tree', 'merge-base'];
}
```

`GitRunner` हर command चलाने से पहले `GitCommands::isAllowed()` से जाँच करता है।

- यह **allow-list** है: जो subcommand इसमें नहीं है वो चलेगा ही नहीं (`GIT_NOT_ALLOWED`), और Logs में `refused` दिखेगा।
- **कोई command रोकना हो:** उसे इस list से हटा दें (जैसे `blame`)।
- **कुछ नया जोड़ना हो:** सोच-समझकर जोड़ें। सिर्फ़ पढ़ने वाले commands जोड़ें, कभी `push`, `commit`, `checkout`, `reset`, `fetch`, `config` जैसे नहीं। साथ में `tests/Unit/GitCommandsTest.php` में test भी बदलें। ये test पक्का करता है कि `push`, `commit`, `fetch` जैसे commands इस list में कभी न आएँ।

बाक़ी सुरक्षा पहले से लगी है:

| रोक | कहाँ |
|---|---|
| Repos read-only mount | `compose.yaml` (`/var/www/html` → `/repos`, `:ro`) |
| Repo folder सिर्फ़ `GIT_REVIEW_REPOS_ROOT` के अंदर (symlink भी जाँचे जाते हैं) | `Services/Git/RepoPath.php` |
| Branch name की जाँच (`-` से शुरू होने वाले option-जैसे नाम मना) | `Services/Git/RefName.php` |
| Timeout 20 s और output limit 20 MB | `config/git-review.php` (`GIT_REVIEW_TIMEOUT`, `GIT_REVIEW_MAX_OUTPUT_BYTES`) |
| Repo की config कोई बाहरी program न चला सके | `GitRunner` (`--no-ext-diff`, `--no-textconv`, `GIT_TERMINAL_PROMPT=0`) |

### 2. Claude (AI) के लिए

फ़ाइल: `.claude/settings.json` → `permissions.deny`

```json
"deny": ["Bash(git:*)", "Bash(sudo:*)", "Bash(php artisan migrate:*)", ...]
```

यह सिर्फ़ Claude को रोकता है, app को नहीं। जैसे `Bash(git:*)` की वजह से Claude terminal में कोई भी `git` command नहीं चला सकता।
