// Replaces the MainActivity that `tauri android init` generates (android.Dockerfile copies it over).
// Android 15+ draws every app edge to edge, and the web view of Android 14/15 (WebView < 136) reports no
// env(safe-area-inset-*), so the page would sit under the status and navigation bars. The activity keeps edge to
// edge but pads the content view by the system bars, the display cutout and the keyboard; the padding shows the
// colour of the app's top bar (base-200 of control-dark / control-light).
package org.newsaggregator.standalone

import android.content.res.Configuration
import android.graphics.Color
import android.os.Bundle
import android.view.View
import androidx.activity.enableEdgeToEdge
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat

class MainActivity : TauriActivity() {
  override fun onCreate(savedInstanceState: Bundle?) {
    enableEdgeToEdge()
    super.onCreate(savedInstanceState)

    val night = resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK == Configuration.UI_MODE_NIGHT_YES
    window.decorView.setBackgroundColor(Color.parseColor(if (night) "#0E1116" else "#F3F4F6"))

    val content = findViewById<View>(android.R.id.content)
    ViewCompat.setOnApplyWindowInsetsListener(content) { view, insets ->
      val bars = insets.getInsets(
        WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime()
      )
      view.setPadding(bars.left, bars.top, bars.right, bars.bottom)
      WindowInsetsCompat.CONSUMED
    }
  }
}
