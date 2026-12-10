// Adds settings that come from the build environment to app.json.
//
// GROUPCADE_CAST_APP_ID: the Google Cast receiver app ID (the same one as Settings > Groupcade on the
// site). It defaults to the live receiver (D6606BE5); set it to point a build at another receiver.
//
// Host sign-in (optional accounts):
// - Sign in with Apple: the capability and the native module.
// - Google sign-in: on iPhone it needs a URL scheme made from the iOS client ID. Put the ID in
//   app.json at expo.extra.googleIosClientId (or the GOOGLE_IOS_CLIENT_ID build variable). While it
//   is empty the app hides the Google button on iPhone; Apple and email still work.
module.exports = ({ config }) => {
  // Default to the live receiver, so `eas update` keeps Cast on even if the EAS environment has no variable.
  const castAppId = (process.env.GROUPCADE_CAST_APP_ID || 'D6606BE5').replace(/[^A-Za-z0-9]/g, '');
  const iosClient = (process.env.GOOGLE_IOS_CLIENT_ID || config.extra?.googleIosClientId || '').trim();
  const plugins = [
    ...(config.plugins || []),
    // Pin the Android Cast SDK: its default ("+", latest) pulls 23.x, which is built with a newer Kotlin
    // than this Expo SDK compiles with, and the Android build fails with "incompatible version of Kotlin".
    ['react-native-google-cast', { receiverAppId: castAppId, androidPlayServicesCastFrameworkVersion: '22.3.1' }],
    'expo-secure-store',
    'expo-apple-authentication',
  ];
  if (iosClient) {
    const id = iosClient.replace(/\.apps\.googleusercontent\.com$/, '');
    plugins.push(['@react-native-google-signin/google-signin', { iosUrlScheme: `com.googleusercontent.apps.${id}` }]);
  }
  return {
    ...config,
    ios: { ...config.ios, usesAppleSignIn: true },
    plugins,
    extra: { ...(config.extra || {}), castAppId, googleIosClientId: iosClient },
  };
};
