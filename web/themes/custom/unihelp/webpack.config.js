const path = require('path');
const { RawSource } = require('webpack').sources;
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const glob = require('glob');

// Dynamically gather all JS files in src/js, excluding init-components.js
const mainJsFiles = glob
  .sync('./src/js/**/*.js', { ignore: ['./src/js/init-components.js'] })
  .map((file) => (file.startsWith('./') ? file : `./${file}`));

/**
 * Emit a simple manifest so Drupal can load hashed assets.
 *
 * The manifest is read in unihelp.theme to map logical entry names
 * (main, bundle, search, styles) to their content-hashed filenames.
 * This lets us serve immutable hashed assets while keeping the Drupal
 * library definitions stable.
 */
class EmitAssetManifestPlugin {
  apply(compiler) {
    compiler.hooks.thisCompilation.tap(
      'EmitAssetManifestPlugin',
      (compilation) => {
        compilation.hooks.processAssets.tap(
          {
            name: 'EmitAssetManifestPlugin',
            stage: compiler.webpack.Compilation.PROCESS_ASSETS_STAGE_SUMMARIZE,
          },
          () => {
            const manifest = {};

            for (const [entryName, entrypoint] of compilation.entrypoints) {
              const files = entrypoint.getFiles();
              manifest[entryName] = { js: [], css: [] };

              files.forEach((file) => {
                if (file.endsWith('.js')) {
                  manifest[entryName].js.push(file);
                } else if (file.endsWith('.css')) {
                  manifest[entryName].css.push(file);
                }
              });
            }

            const manifestJson = JSON.stringify(manifest, null, 2);
            compilation.emitAsset(
              'asset-manifest.json',
              new RawSource(manifestJson),
            );
          },
        );
      },
    );
  }
}

module.exports = {
  entry: {
    main: mainJsFiles,
    bundle: './src/js/init-components.js',
    search: './src/js/search/index.jsx',
    i18n: './src/js/i18n/index.js',
    styles: './src/scss/styles.scss',
  },
  output: {
    filename: 'js/[name].[contenthash:8].js',
    chunkFilename: 'js/[id].[contenthash:8].js',
    path: path.resolve(__dirname, 'dist'),
    publicPath: '/themes/custom/unihelp/dist/',
    clean: true,
  },
  module: {
    rules: [
      {
        test: /\.(js|jsx)$/,
        exclude: /node_modules/,
        use: {
          loader: 'babel-loader',
          options: {
            presets: ['@babel/preset-env'],
          },
        },
      },
      {
        test: /\.scss$/,
        use: [
          MiniCssExtractPlugin.loader,
          'css-loader',
          {
            loader: 'sass-loader',
            options: {
              additionalData: `$debug_mode: true;`,
              sassOptions: {
                includePaths: [path.resolve(__dirname, 'src/scss')],
              },
            },
          },
        ],
      },
      {
        test: /\.(woff|ttf|eot|svg)$/,
        type: 'asset/resource',
        generator: {
          filename: 'fonts/[name][ext]',
        },
      },
      {
        test: /\.(jpg|png|gif)$/,
        type: 'asset/resource',
        generator: {
          filename: 'images/[name][ext]',
        },
      },
    ],
  },
  plugins: [
    new MiniCssExtractPlugin({
      filename: 'css/[name].[contenthash:8].css',
    }),
    new CopyWebpackPlugin({
      patterns: [
        {
          from: 'node_modules/@uh-design-system/component-library/dist/component-library/component-library.css',
          to: 'css/component-library.css',
        },
      ],
    }),
    new EmitAssetManifestPlugin(),
  ],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'src'),
      '@scss': path.resolve(__dirname, 'src/scss'),
      '@base': path.resolve(__dirname, 'src/scss/base'),
      '@uh-design-system/component-library': path.resolve(
        __dirname,
        'node_modules/@uh-design-system/component-library',
      ),
    },
    extensions: ['.js', '.jsx', '.ts', '.tsx', '.json', '.mjs', '.cjs'],
  },
  mode: 'production',
};
