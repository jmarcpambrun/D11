const path = require('path');
const fs = require('fs');
const webpack = require('webpack');
const TerserPlugin = require('terser-webpack-plugin');

function getDirectories(srcpath) {
  return fs
    .readdirSync(srcpath)
    .filter((item) => fs.statSync(path.join(srcpath, item)).isDirectory());
}

module.exports = [];
// Two builds are made for every plugin:
// - "legacy": for Drupal 10 and 11, which provide CKEditor 5 as a DLL build
//   (window.CKEditor5.dll). Output: js/build/<plugin>.js.
// - "umd": for Drupal 12+, which provides CKEditor 5 as a UMD build
//   (window.CKEDITOR). Output: js/build/<plugin>.umd.js.
// The right file is chosen in AiCKEditorHooks::libraryInfoAlter().
// @see https://www.drupal.org/node/3581531
const variants = {
  legacy: {
    suffix: '',
    plugins: () => [
      // It is possible to require the ckeditor5-dll.manifest.json used in
      // core/node_modules rather than having to install CKEditor 5 here.
      // However, that requires knowing the location of that file relative to
      // where your module code is located.
      new webpack.DllReferencePlugin({
        manifest: require('./node_modules/ckeditor5/build/ckeditor5-dll.manifest.json'), // eslint-disable-line global-require, import/no-unresolved
        scope: 'ckeditor5/src',
        name: 'CKEditor5.dll',
      }),
    ],
    externals: [],
  },
  umd: {
    suffix: '.umd',
    plugins: () => [],
    externals: [
      function ({ request }, callback) {
        // Map all ckeditor5 imports to the CKEDITOR UMD global.
        if (request === 'ckeditor5' || request.startsWith('ckeditor5/')) {
          return callback(null, 'CKEDITOR');
        }
        // Map @ckeditor/* package imports to the CKEDITOR UMD global.
        if (request.startsWith('@ckeditor/')) {
          return callback(null, 'CKEDITOR');
        }
        callback();
      },
    ],
  },
};

// Loop through every subdirectory in src, each a different plugin, and build
// each one in ./build, once per variant.
getDirectories('./js/ckeditor5_plugins').forEach((dir) => {
  Object.values(variants).forEach((variant) => {
    const bc = {
      mode: 'production',
      optimization: {
        minimize: true,
        minimizer: [
          new TerserPlugin({
            terserOptions: {
              format: {
                comments: false,
              },
            },
            test: /\.js(\?.*)?$/i,
            extractComments: false,
          }),
        ],
        moduleIds: 'named',
      },
      entry: {
        path: path.resolve(
          __dirname,
          'js/ckeditor5_plugins',
          dir,
          'src/index.js',
        ),
      },
      output: {
        path: path.resolve(__dirname, './js/build'),
        filename: `${dir}${variant.suffix}.js`,
        library: ['CKEditor5', dir],
        libraryTarget: 'umd',
        libraryExport: 'default',
      },
      plugins: variant.plugins(),
      externals: variant.externals,
      module: {
        rules: [{ test: /\.svg$/, use: 'raw-loader' }],
      },
    };

    module.exports.push(bc);
  });
});
