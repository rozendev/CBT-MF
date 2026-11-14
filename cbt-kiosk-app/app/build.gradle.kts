import org.jetbrains.kotlin.gradle.dsl.JvmTarget

fun toJavaStringLiteral(value: String): String {
    val sb = StringBuilder("\"")
    for (ch in value) {
        when (ch) {
            '\\' -> sb.append("\\\\")
            '"' -> sb.append("\\\"")
            '\n' -> sb.append("\\n")
            '\r' -> sb.append("\\r")
            '\t' -> sb.append("\\t")
            else -> sb.append(ch)
        }
    }
    sb.append("\"")
    return sb.toString()
}

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

android {
    namespace = "id.sch.cbt.kiosk"
    compileSdk = 36
    buildToolsVersion = "35.0.0"

    providers.gradleProperty("CBT_BRANDING_RES_DIR").orNull?.let { directory ->
        sourceSets.getByName("release").res.srcDir(directory)
    }

    defaultConfig {
        applicationId = "id.sch.cbt.kiosk"
        minSdk = 28
        targetSdk = 36
        versionCode = 2
        versionName = "1.1.0"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"

        val kioskAppSecret = providers.gradleProperty("CBT_KIOSK_APP_SECRET").orNull
            ?: System.getenv("KIOSK_APP_SECRET")
            ?: ""
        buildConfigField("String", "KIOSK_APP_SECRET", toJavaStringLiteral(kioskAppSecret))
    }
    
    buildFeatures {
        viewBinding = true
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    signingConfigs {
        // Kunci rilis tinggal di luar repo; path dan sandinya dibaca dari
        // ~/.gradle/gradle.properties. Kalau propertinya tidak ada — mesin lain,
        // CI, kontributor baru — varian rilis tetap bisa dibangun, hanya keluar
        // tanpa tanda tangan. Lebih baik begitu daripada build yang gagal total
        // hanya karena tidak memegang kunci.
        val storePath = if (providers.gradleProperty("CBT_CLI_UNSIGNED").orNull == "true") null
            else providers.gradleProperty("CBT_KIOSK_STORE_FILE").orNull
        if (storePath != null) {
            create("release") {
                storeFile = file(storePath)
                storePassword = providers.gradleProperty("CBT_KIOSK_STORE_PASSWORD").get()
                keyAlias = providers.gradleProperty("CBT_KIOSK_KEY_ALIAS").get()
                keyPassword = providers.gradleProperty("CBT_KIOSK_KEY_PASSWORD").get()
            }
        }
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.findByName("release")
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
        }
    }

    testOptions {
        // Stub android.jar melempar "not mocked" untuk android.util.Log dkk.
        // Kode yang diuji di sini memang mencatat log di jalur galatnya, dan
        // itu bukan yang sedang diuji — biarkan mengembalikan nilai bawaan.
        unitTests.isReturnDefaultValues = true
        // Exercise the real layouts/theme on the JVM without starting kiosk services.
        // https://robolectric.org/getting-started/
        unitTests.isIncludeAndroidResources = true
    }
}

kotlin {
    compilerOptions {
        jvmTarget.set(JvmTarget.JVM_17)
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.17.0")
    implementation("androidx.appcompat:appcompat:1.7.1")
    implementation("com.google.android.material:material:1.14.0")
    implementation("androidx.webkit:webkit:1.16.0")

    // Root detection; 0.1.2 supports current Android devices and 16 KB pages.
    implementation("com.scottyab:rootbeer-lib:0.1.2")

    // Testing
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.robolectric:robolectric:4.16.1")
    // org.json di android.jar hanya stub; unit test butuh implementasi asli.
    testImplementation("org.json:json:20231013")
    androidTestImplementation("androidx.test.ext:junit:1.3.0")
    androidTestImplementation("androidx.test.espresso:espresso-core:3.7.0")
}
