FROM node:22-alpine AS vue-build

WORKDIR /workspace/vue-app
COPY vue-app/package.json vue-app/package-lock.json ./
RUN npm ci
COPY vue-app/ ./
RUN npm run build

FROM nginx:stable-alpine AS web
COPY frontend/ /usr/share/nginx/html/
COPY --from=vue-build /workspace/vue-app/dist/ /usr/share/nginx/html/app/
COPY deploy/nginx/default.conf /etc/nginx/conf.d/default.conf

EXPOSE 80