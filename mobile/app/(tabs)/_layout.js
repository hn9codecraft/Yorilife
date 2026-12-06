import { Tabs } from 'expo-router'
import { StatusBar } from 'expo-status-bar'
import { useTranslation } from 'react-i18next'
import { familyFor } from '../../src/theme/tokens.js'
import { useLang } from '../../src/components/ui.js'
import { AppTabBar } from '../../src/components/AppTabBar.js'
import { useTabBarLayout } from '../../src/theme/layout.js'
import { stackHeaderOptions } from '../../src/theme/chrome.js'
import { useTheme } from '../../src/theme/ThemeContext.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'

export default function TabsLayout() {
  const { t } = useTranslation()
  const { user } = useSession()
  const managesTeam = Boolean(user?.managesTeam)
  const { unreadCount } = useNotifications()
  const { colors } = useTheme()
  const language = useLang()
  const fontFamily = familyFor(language, 'medium')
  const tabBar = useTabBarLayout()
  const header = stackHeaderOptions(colors, fontFamily)

  return (
    <>
    <StatusBar style="light" />
    <Tabs
      tabBar={(props) => <AppTabBar {...props} unreadCount={unreadCount} />}
      safeAreaInsets={{ bottom: 0 }}
      screenOptions={{
        ...header,
        tabBarStyle: {
          position: 'absolute',
          left: 0,
          right: 0,
          bottom: 0,
          height: tabBar.height,
          paddingTop: 0,
          paddingBottom: 0,
          backgroundColor: 'transparent',
          borderTopColor: colors.glassBorder,
          elevation: 0,
        },
        tabBarActiveTintColor: colors.link,
        tabBarInactiveTintColor: colors.navMuted,
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: t('tabs.home'),
          tabBarTestID: 'tab-home',
        }}
      />
      <Tabs.Screen
        name="entry"
        options={{
          title: t('tabs.entry'),
          tabBarTestID: 'tab-entry',
        }}
      />
      <Tabs.Screen
        name="team"
        options={{
          title: t('tabs.team'),
          headerShown: false,
          href: managesTeam ? '/(tabs)/team' : null,
          tabBarTestID: 'tab-team',
        }}
      />
      <Tabs.Screen
        name="bonus"
        options={{
          title: t('bonus.title'),
          headerShown: false,
          // Not href: null. This expo-router sends a focused hidden tab back to Home.
          // AppTabBar skips this route by name, so it still has no tab button.
          href: '/(tabs)/bonus',
        }}
      />
      <Tabs.Screen
        name="announcement"
        options={{
          title: t('tabs.announcement'),
          headerShown: false,
          tabBarTestID: 'tab-announcement',
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: t('tabs.profile'),
          tabBarTestID: 'tab-profile',
        }}
      />
      <Tabs.Screen
        name="notifications"
        options={{
          href: '/notifications',
          title: t('notify.centre'),
        }}
      />
    </Tabs>
    </>
  )
}
