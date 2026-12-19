FROM golang:1.27-alpine AS build
WORKDIR /src
# Modules first: cached until go.mod or go.sum changes.
COPY go.mod go.sum ./
RUN go mod download
COPY . .
# Without cgo the binary is static and runs in an image that has no libc.
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /fetcher ./cmd/fetcher

# No shell or package manager, only CA certificates and a non-root user
FROM gcr.io/distroless/static-debian13:nonroot
COPY --from=build /fetcher /fetcher
ENTRYPOINT ["/fetcher"]
