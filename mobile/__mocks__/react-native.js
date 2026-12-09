module.exports = {
  Linking: {
    openURL: jest.fn().mockResolvedValue(true),
  },
  Share: {
    share: jest.fn().mockResolvedValue({ action: 'sharedAction' }),
  },
  StyleSheet: {
    create: (styles) => styles,
  },
  Platform: {
    OS: 'ios',
    select: (obj) => obj.ios ?? obj.default,
  },
  I18nManager: {
    isRTL: true,
    allowRTL: jest.fn(),
    forceRTL: jest.fn(),
  },
  View: 'View',
  Text: 'Text',
  Image: 'Image',
};
